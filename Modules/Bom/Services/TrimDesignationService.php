<?php

namespace Modules\Bom\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Trim material designations (old TrimMaterialDesignationCreation): a series, construction, plug / disc material and running number
 * give the designation (TD + series + running number + suffix; series 21 uses TD30), with the component codes that make the trim.
 */
class TrimDesignationService
{
    public static function isGlobe(string $series): bool
    {
        return in_array($series, config('fcc_bom_trim.globe'), true);
    }

    /**
     * The suffix as the old screen worked it out: N (NACE), S (soft seat), F (fire safe) or, for series 21, L (laminated),
     * then M for a NACE-only butterfly trim, N in front for a soft-seat-only series 20 trim, and X for a special.
     */
    public function suffix(string $series, bool $nace, bool $softSeat, bool $firesafe, bool $laminated, bool $special): string
    {
        $q = DB::table('bom_trim_suffixes')->where('nace', $nace)->where('soft_seat', $softSeat);
        $series === '21' && $laminated ? $q->where('laminated', true) : $q->where('firesafe', $series === '21' ? false : $firesafe);
        $found = $q->orderBy('id')->value('suffix');
        $fireOrLaminated = $series === '21' ? $laminated : $firesafe;
        $suffix = match (true) {
            $found === null => '',
            $nace && ! $fireOrLaminated && ! $softSeat && in_array($series, ['20', '21'], true) => $found.'M',
            ! $nace && ! $fireOrLaminated && $softSeat && $series === '20' => 'N'.$found,
            default => (string) $found,
        };

        return $suffix.($special ? 'X' : '');
    }

    public function designation(string $series, string $logicNo, string $suffix): string
    {
        return ($series === '21' ? 'TD30' : "TD{$series}").$logicNo.$suffix;
    }

    /** The next free running number in a series: one more than the highest in use, two digits at least. */
    public function nextLogicNo(string $series): string
    {
        $max = DB::table('bom_trim_designations')->where('product_series', $series)->pluck('logic_no')->filter(fn ($n) => ctype_digit((string) $n))->map(fn ($n) => (int) $n)->max();

        return str_pad((string) (($max ?? 0) + 1), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Adds ($id null) or changes a designation. $data: std_spl, part_status, product_series, construction, trim_type, plug_moc, logic_no, plug_stem_con,
     * nace, soft_seat, firesafe, laminated, matl_form_combination, ga_num, materials [], components [], remarks, spl_remarks.
     */
    public function save(?int $id, array $data, User $by): string
    {
        $old = $id ? (DB::table('bom_trim_designations')->find($id) ?? throw ValidationException::withMessages(['trim' => 'That designation no longer exists.'])) : null;
        $s = fn (string $k, int $max = 30) => mb_substr(trim((string) ($data[$k] ?? '')), 0, $max);
        $series = $s('product_series', 4);
        $special = (int) ($data['std_spl'] ?? 0) === 1;
        $flags = ['nace' => (bool) ($data['nace'] ?? false), 'soft_seat' => (bool) ($data['soft_seat'] ?? false), 'firesafe' => (bool) ($data['firesafe'] ?? false), 'laminated' => (bool) ($data['laminated'] ?? false)];
        if ($series === '21') {
            $flags['firesafe'] = false;
        } else {
            $flags['laminated'] = false;
        }
        $errors = [];
        if (! isset(config('fcc_bom_trim.series')[$series])) {
            $errors['trim.product_series'] = 'Choose the product series.';
        }
        if ($s('construction') === '') {
            $errors['trim.construction'] = 'Choose the construction.';
        }
        if ($s('plug_moc') === '') {
            $errors['trim.plug_moc'] = self::isGlobe($series) ? 'Choose the plug material.' : 'Choose the disc material.';
        }
        if (self::isGlobe($series) && $s('ga_num') === '') {
            $errors['trim.ga_num'] = 'Choose the GA number.';
        }
        if (! ctype_digit($s('logic_no', 10))) {
            $errors['trim.logic_no'] = 'Give the running number (digits only).';
        }
        if ($special && $s('spl_remarks', 500) === '') {
            $errors['trim.spl_remarks'] = 'Give the special remarks.';
        }
        if (! in_array((int) ($data['part_status'] ?? 1), [1, 2, 3, 4], true)) {
            $errors['trim.part_status'] = 'Choose a status.';
        }
        $group = self::isGlobe($series) ? 'globe' : 'butterfly';
        $components = [];
        foreach (array_keys(config("fcc_bom_trim.components.{$group}")) as $k) {
            $v = mb_substr(trim((string) ($data['components'][$k] ?? '')), 0, 60);
            if ($v !== '') {
                $components[$k] = $v;
            }
        }
        if ($components === [] && $errors === []) {
            $errors['trim.components'] = 'Give at least one component code.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $suffix = $this->suffix($series, $flags['nace'], $flags['soft_seat'], $flags['firesafe'], $flags['laminated'], $special);
        $designation = $this->designation($series, $s('logic_no', 10), $suffix);
        // Designations brought over from the old system keep their text while what makes it up is unchanged.
        if ($old && $old->product_series === $series && $old->logic_no === $s('logic_no', 10) && (string) $old->suffix === $suffix) {
            $designation = $old->designation;
        }
        if (DB::table('bom_trim_designations')->where('designation', $designation)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            throw ValidationException::withMessages(['trim.logic_no' => "Trim designation {$designation} already exists."]);
        }
        $materials = [];
        foreach (array_keys(config('fcc_bom_trim.materials')) as $k) {
            if (($v = mb_substr(trim((string) ($data['materials'][$k] ?? '')), 0, 20)) !== '') {
                $materials[$k] = $v;
            }
        }
        $values = $flags + ['designation' => $designation, 'std_spl' => $special ? 1 : 0, 'product_series' => $series, 'construction' => $s('construction', 10),
            'trim_type' => $s('trim_type', 10) ?: null, 'plug_moc' => $s('plug_moc', 10), 'logic_no' => $s('logic_no', 10), 'suffix' => $suffix, 'plug_stem_con' => $s('plug_stem_con', 10) ?: null,
            'matl_form_combination' => $s('matl_form_combination', 10) ?: null, 'materials' => json_encode($materials), 'components' => json_encode($components),
            'ga_num' => $s('ga_num', 20) ?: null, 'part_status' => (int) ($data['part_status'] ?? 1), 'remarks' => $s('remarks', 500) ?: null,
            'spl_remarks' => $special ? $s('spl_remarks', 500) : null, 'updated_by_code' => $by->empcode, 'updated_at' => now()];
        if ($old) {
            DB::table('bom_trim_designations')->where('id', $old->id)->update($values);
        } else {
            DB::table('bom_trim_designations')->insert($values + ['created_by_code' => $by->empcode, 'entered_on' => now()->toDateString(), 'created_at' => now()]);
        }

        return $designation;
    }
}

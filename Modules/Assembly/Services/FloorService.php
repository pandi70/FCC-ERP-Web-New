<?php

namespace Modules\Assembly\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Stores\Services\IssueService;

/**
 * Assembly floor (plan step 2a): the assembly running card (C# Production "Assembly Running Card", ARC_*) and the
 * assembly WIP details (desktop Assembly_WIP_Details, Assembly_Testdetails). Together they give the date assembly was
 * completed, which the AIR delay-reason rule reads.
 */
class FloorService
{
    public function __construct(private IssueService $issues) {}

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }

    /** Valve serials of a work order for the running card: without a card (new) or with one. */
    public function cardSerials(int $unit, string $wo, bool $withCard): Collection
    {
        return DB::table('mrp_serials as s')->leftJoin('work_order_lines as l', 'l.serial_no', '=', 's.serial_no')
            ->leftJoin('asm_running_cards as c', 'c.serial_no', '=', 's.serial_no')
            ->where('s.unit', $unit)->where('s.wo_no', $wo)->where('s.spare', false)
            ->when($withCard, fn ($q) => $q->whereNotNull('c.id'), fn ($q) => $q->whereNull('c.id')->where('s.status', '<>', 4))
            ->orderBy('s.serial_no')->get(['s.serial_no', 's.tag_no', 'c.card_no', 'c.card_date', 'c.valve_calibration_on']);
    }

    /** Work orders with valve serials still without a running card (New card picker). */
    public function pendingWorkOrders(int $unit, string $term = ''): Collection
    {
        return DB::table('mrp_serials as s')->leftJoin('asm_running_cards as c', 'c.serial_no', '=', 's.serial_no')
            ->leftJoin('work_orders as w', 'w.wo_no', '=', 's.wo_no')->leftJoin('customers as cu', 'cu.id', '=', 'w.customer_id')
            ->where('s.unit', $unit)->where('s.spare', false)->where('s.status', '<>', 4)->whereNull('c.id')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('s.wo_no', 'like', "%{$term}%")->orWhere('s.serial_no', 'like', "%{$term}%")
                ->orWhere('w.project', 'like', "%{$term}%")->orWhere('cu.company_name', 'like', "%{$term}%")))
            ->groupBy('s.wo_no', 'w.project', 'cu.company_name')->orderByDesc('s.wo_no')->limit(100)
            ->get(['s.wo_no', 'w.project', 'cu.company_name as customer', DB::raw('COUNT(*) as pending')]);
    }

    /** Recent running cards, for the list. */
    public function cards(int $unit, string $term = ''): Collection
    {
        return DB::table('asm_running_cards')->where('unit', $unit)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('wo_no', 'like', "%{$term}%")->orWhere('serial_no', 'like', "%{$term}%")->orWhere('card_no', 'like', "%{$term}%")))
            ->orderByDesc('card_no')->limit(100)->get();
    }

    /** Valve details tab: the serial's spec sheet values (read only). @return array<string, string> */
    public function valveDetails(string $serial): array
    {
        $l = DB::table('work_order_lines')->where('serial_no', $serial)->first(['description', 'valve_size', 'rating', 'model', 'body_material', 'trim_material', 'spec']);
        if ($l === null) {
            return [];
        }
        $base = array_filter(['Description' => $l->description, 'Model' => $l->model, 'Size' => $l->valve_size, 'Rating' => $l->rating, 'Body material' => $l->body_material, 'Trim material' => $l->trim_material]);

        return $base + array_map('strval', array_filter(json_decode((string) $l->spec, true) ?: [], fn ($v) => $v !== null && $v !== ''));
    }

    /** Blank data for every tab, with saved values filled in. @return array<string, mixed> */
    public function cardData(?object $card): array
    {
        $saved = json_decode((string) ($card->data ?? ''), true) ?: [];
        $out = [];
        foreach (config('fcc_assembly_card') as $tab => $def) {
            foreach (array_keys($def['f'] ?? []) as $k) {
                $out[$tab]['f'][$k] = (string) ($saved[$tab]['f'][$k] ?? '');
            }
            foreach ($def['g'] ?? [] as $g => $grid) {
                foreach (array_keys($grid['rows']) as $r) {
                    foreach (array_keys($grid['cols']) as $c) {
                        $out[$tab]['g'][$g][$r][$c] = (string) ($saved[$tab]['g'][$g][$r][$c] ?? '');
                    }
                }
            }
            if (isset($def['x'])) {
                $out[$tab]['x'] = [];
                foreach (array_slice(array_values($saved[$tab]['x'] ?? []), 0, $def['x']['max']) as $row) {
                    $out[$tab]['x'][] = array_map(fn ($c) => (string) ($row[$c] ?? ''), array_combine(array_keys($def['x']['cols']), array_keys($def['x']['cols'])));
                }
            }
            foreach (array_keys($def['s'] ?? []) as $k) {
                // sign-offs that moved tab (pressure test witnesses were on Functional tests) are read from the old place
                $v = $saved[$tab]['s'][$k] ?? (isset($def['s_from']) ? ($saved[$def['s_from']]['s'][$k] ?? []) : []);
                $out[$tab]['s'][$k] = ['by' => (string) ($v['by'] ?? ''), 'on' => (string) ($v['on'] ?? '')];
            }
        }

        return $out;
    }

    /**
     * Rows of a grid as shown: the labels follow the valve type when the grid has names; rows the type does not use are left out.
     *
     * @param  array<string, mixed>  $grid  config grid
     * @param  array<string, mixed>  $values  the tab's data (its f holds the valve type)
     * @return array<string, string>
     */
    public static function rows(array $grid, array $values): array
    {
        if (! isset($grid['names'])) {
            return $grid['rows'];
        }
        $type = (string) ($values['f'][$grid['names']['field']] ?? '');

        return array_filter($grid['names'][$type] ?? $grid['names'][''], fn ($label) => $label !== '');
    }

    /** Columns of a grid as shown (hidden ones stay in the data). @return array<string, string> */
    public static function cols(array $grid): array
    {
        return array_diff_key($grid['cols'], array_flip($grid['hide'] ?? []));
    }

    /**
     * Part picker of the material tab (desktop SelectPartnumber): parts on the serial's issue orders first, then the part master.
     *
     * @return Collection<int, object{part_number: string, description: ?string, mat_code: ?string, issued: bool}>
     */
    public function partChoices(string $serial, string $term = ''): Collection
    {
        $issued = DB::table('str_issue_orders as o')->join('str_issue_order_lines as l', 'l.iss_no', '=', 'o.iss_no')
            ->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'l.part_number')
            ->where('o.serial_no', $serial)->where('o.completed', '<>', 5)
            ->distinct()->orderBy('l.part_number')->get(['l.part_number', 'p.description', 'p.mat_code'])
            ->map(fn ($r) => (object) ['part_number' => $r->part_number, 'description' => $r->description, 'mat_code' => $r->mat_code, 'issued' => true]);
        $term = trim($term);
        if (mb_strlen($term) < 3) {
            return $issued;
        }
        $plain = str_replace(['-', ' '], '', $term);
        $more = DB::table('bom_part_numbers')->whereNotIn('part_number', $issued->pluck('part_number'))
            ->where(fn ($q) => $q->where('part_number', 'like', "%{$term}%")->orWhereRaw("REPLACE(REPLACE(part_number, '-', ''), ' ', '') like ?", ["%{$plain}%"])
                ->orWhere('description', 'like', "%{$term}%")->orWhere('mat_code', 'like', "%{$term}%"))
            ->orderBy('part_number')->limit(30)->get(['part_number', 'description', 'mat_code'])
            ->map(fn ($r) => (object) ['part_number' => $r->part_number, 'description' => $r->description, 'mat_code' => $r->mat_code, 'issued' => false]);

        return $issued->concat($more)->values();
    }

    /** Material code of a part number from the part master, or null. */
    public function matCode(string $part): ?string
    {
        $part = trim($part);

        return $part === '' ? null : DB::table('bom_part_numbers')->where('part_number', $part)->value('mat_code');
    }

    /**
     * Save the running card of a valve serial; the card and its number are made on the first save.
     *
     * @param  array<string, mixed>  $d  as cardData()
     */
    public function saveCard(int $unit, string $serial, array $d, User $by, ?string $cardDate = null): object
    {
        $s = DB::table('mrp_serials as s')->leftJoin('work_order_lines as l', 'l.serial_no', '=', 's.serial_no')
            ->where('s.unit', $unit)->where('s.serial_no', $serial)->where('s.spare', false)->first(['s.serial_no', 's.wo_no']);
        if ($s === null) {
            throw ValidationException::withMessages(['serial' => 'Invalid running card number: choose a valve serial number.']);
        }
        $before = $this->cardData(DB::table('asm_running_cards')->where('serial_no', $s->serial_no)->first());
        $data = [];
        foreach (config('fcc_assembly_card') as $tab => $def) {
            foreach (array_keys($def['f'] ?? []) as $k) {
                $value = $this->text($d[$tab]['f'][$k] ?? '', 100);
                if (isset($def['choices'][$k]) && $value !== '' && ! isset($def['choices'][$k][$value])) {
                    throw ValidationException::withMessages(["{$tab}.f.{$k}" => 'Kindly choose from the list.']);
                }
                if (in_array($k, $def['emp'] ?? [], true)) {
                    $value = $this->employee($value, "{$tab}.f.{$k}") ?? '';
                }
                $data[$tab]['f'][$k] = $value;
            }
            foreach ($def['g'] ?? [] as $g => $grid) {
                $shown = self::rows($grid, $data[$tab] ?? []);
                // valve type changed: rows the new type does not use still hold the old type's values (desktop ClearRowsOfPreviousType)
                $retyped = isset($grid['names']) && ($before[$tab]['f'][$grid['names']['field']] ?? '') !== ($data[$tab]['f'][$grid['names']['field']] ?? '');
                foreach (array_keys($grid['rows']) as $r) {
                    foreach (array_keys($grid['cols']) as $c) {
                        $data[$tab]['g'][$g][$r][$c] = $retyped && ! isset($shown[$r]) ? '' : $this->text($d[$tab]['g'][$g][$r][$c] ?? '', 50);
                    }
                }
            }
            if (isset($def['x'])) {
                $rows = [];
                foreach (array_values($d[$tab]['x'] ?? []) as $i => $row) {
                    $clean = array_map(fn ($c) => $this->text($row[$c] ?? '', 100), array_combine(array_keys($def['x']['cols']), array_keys($def['x']['cols'])));
                    if (implode('', $clean) === '') {
                        continue;
                    }
                    if ($clean['component'] === '') {
                        throw ValidationException::withMessages(["{$tab}.x.{$i}.component" => 'Kindly enter the component name of each additional row.']);
                    }
                    $rows[] = $clean;
                }
                if (count($rows) > $def['x']['max']) {
                    throw ValidationException::withMessages(["{$tab}.x" => "Only {$def['x']['max']} additional components can be added."]);
                }
                $data[$tab]['x'] = $rows;
            }
            foreach (array_keys($def['s'] ?? []) as $k) {
                $field = "{$tab}.s.{$k}";
                $who = $this->employee($d[$tab]['s'][$k]['by'] ?? null, "{$field}.by");
                $on = trim((string) ($d[$tab]['s'][$k]['on'] ?? ''));
                if ($who !== null && $on === '') {
                    throw ValidationException::withMessages(["{$field}.on" => 'Kindly enter the date.']);
                }
                $data[$tab]['s'][$k] = ['by' => $who ?? '', 'on' => $on !== '' ? $this->date($on, "{$field}.on")->toDateString() : ''];
            }
        }
        $calib = $data['functional']['s']['valve_calibration'] ?? ['by' => '', 'on' => ''];
        $values = ['data' => json_encode($data), 'valve_calibration_by' => $calib['by'] ?: null, 'valve_calibration_on' => $calib['by'] !== '' ? $calib['on'] : null,
            'updated_by_code' => $this->code($by), 'updated_at' => now()];

        return DB::transaction(function () use ($unit, $s, $values, $by, $cardDate) {
            $card = DB::table('asm_running_cards')->where('serial_no', $s->serial_no)->lockForUpdate()->first();
            if ($card === null) {
                $no = $this->issues->number('running_card', '', 5, 'asm_running_cards', 'card_no', $unit);
                DB::table('asm_running_cards')->insert($values + ['unit' => $unit, 'card_no' => $no, 'card_date' => $this->date($cardDate ?? now(), 'card_date')->toDateString(),
                    'wo_no' => $s->wo_no, 'serial_no' => $s->serial_no, 'created_by_code' => $this->code($by), 'created_at' => now()]);
            } else {
                DB::table('asm_running_cards')->where('id', $card->id)->update($values);
            }

            return DB::table('asm_running_cards')->where('serial_no', $s->serial_no)->first();
        });
    }

    /**
     * Serials for the WIP details: new = valve serials not yet through assembly with no WIP row; modify = with a row and not
     * fully despatched; view = with a row.
     */
    public function wipSerials(int $unit, string $wo, string $mode): Collection
    {
        return DB::table('mrp_serials as s')->leftJoin('work_order_lines as l', 'l.serial_no', '=', 's.serial_no')
            ->leftJoin('asm_wip_details as w', 'w.serial_no', '=', 's.serial_no')->leftJoin('asm_running_cards as c', 'c.serial_no', '=', 's.serial_no')
            ->where('s.unit', $unit)->where('s.wo_no', $wo)->where('s.spare', false)
            ->when($mode === 'new', fn ($q) => $q->whereNull('w.id')->whereRaw('s.qty - s.fg_qty > 0')->where('s.status', '<>', 4))
            ->when($mode === 'modify', fn ($q) => $q->whereNotNull('w.id')->whereRaw('s.qty - s.despatch_qty - s.fg_to_component_qty > 0'))
            ->when($mode === 'view', fn ($q) => $q->whereNotNull('w.id'))
            ->orderBy('s.serial_no')
            ->get(['s.serial_no', 's.tag_no', 'l.exworks_date', 'w.receipt_on', 'w.technician_by', 'w.act_paint_na', 'w.act_paint_on', 'w.valve_paint_na', 'w.valve_paint_on',
                'w.valve_primer_on', 'w.remarks', 'c.valve_calibration_on']);
    }

    /**
     * @param  array<string, mixed>  $d  receipt, receipt_on, technician_by, technician_on, act_paint_na, act_paint_by, act_paint_on,
     *                                   valve_paint_na, valve_paint_by, valve_paint_on, valve_primer_id, valve_primer_on, remarks
     */
    public function saveWip(int $unit, string $serial, array $d, User $by, bool $new): void
    {
        $s = DB::table('mrp_serials as s')->leftJoin('work_order_lines as l', 'l.serial_no', '=', 's.serial_no')
            ->where('s.unit', $unit)->where('s.serial_no', $serial)->where('s.spare', false)->first(['s.serial_no', 's.wo_no']);
        if ($s === null) {
            throw ValidationException::withMessages(['serial' => 'Choose a valve serial number.']);
        }
        $exists = DB::table('asm_wip_details')->where('serial_no', $serial)->exists();
        if ($new && $exists) {
            throw ValidationException::withMessages(['serial' => 'WIP details are already entered for this serial number.']);
        }
        if (! $new && ! $exists) {
            throw ValidationException::withMessages(['serial' => 'No WIP details for this serial number.']);
        }
        $receipt = ! empty($d['receipt']);
        $tech = $this->employee($d['technician_by'] ?? null, 'technician_by');
        $values = [
            'receipt' => $receipt, 'receipt_on' => $receipt ? $this->date($d['receipt_on'] ?? now(), 'receipt_on')->toDateString() : null,
            'technician_by' => $tech, 'technician_on' => $tech ? $this->date($d['technician_on'] ?? now(), 'technician_on')->toDateString() : null,
            'remarks' => $this->text($d['remarks'] ?? '', 300) ?: null,
        ];
        foreach (['act_paint', 'valve_paint'] as $p) {
            $na = ! empty($d["{$p}_na"]);
            $who = $na ? null : $this->employee($d["{$p}_by"] ?? null, "{$p}_by");
            $values += ["{$p}_na" => $na, "{$p}_by" => $who, "{$p}_on" => $who ? $this->date($d["{$p}_on"] ?? now(), "{$p}_on")->toDateString() : null];
        }
        $primer = (int) ($d['valve_primer_id'] ?? 0);
        if ($primer > 0 && ! DB::table('lookup_values')->where('list', 'valve_primer')->where('legacy_id', $primer)->exists()) {
            throw ValidationException::withMessages(['valve_primer_id' => 'Choose the valve primer from the list.']);
        }
        $values += ['valve_primer_id' => $primer ?: null, 'valve_primer_on' => $primer ? $this->date($d['valve_primer_on'] ?? now(), 'valve_primer_on')->toDateString() : null,
            'updated_by_code' => $this->code($by), 'updated_at' => now()];

        if ($new) {
            DB::table('asm_wip_details')->insert($values + ['unit' => $unit, 'wo_no' => $s->wo_no, 'serial_no' => $serial, 'created_at' => now()]);
        } else {
            DB::table('asm_wip_details')->where('serial_no', $serial)->update($values);
        }
    }

    /**
     * Serials for packing box ready (desktop Packingboxready), modes as the WIP details: new = valve serials not yet through
     * assembly with no box, modify = with a box and not fully despatched, view = with a box.
     */
    public function boxSerials(int $unit, string $wo, string $mode): Collection
    {
        return DB::table('mrp_serials as s')->leftJoin('work_order_lines as l', 'l.serial_no', '=', 's.serial_no')
            ->leftJoin('asm_packing_box_ready as b', 'b.serial_no', '=', 's.serial_no')
            ->where('s.unit', $unit)->where('s.wo_no', $wo)->where('s.spare', false)
            ->when($mode === 'new', fn ($q) => $q->whereNull('b.id')->whereRaw('s.qty - s.fg_qty > 0')->where('s.status', '<>', 4))
            ->when($mode === 'modify', fn ($q) => $q->whereNotNull('b.id')->whereRaw('s.qty - s.despatch_qty - s.fg_to_component_qty > 0'))
            ->when($mode === 'view', fn ($q) => $q->whereNotNull('b.id'))
            ->orderBy('s.serial_no')->get(['s.serial_no', 's.tag_no', 'l.exworks_date', 'b.ready_by', 'b.ready_on']);
    }

    /** Mark the packing box ready, change it, or (modify with ready unticked) take the mark off, as the desktop did. */
    public function saveBox(int $unit, string $serial, bool $ready, ?string $by, mixed $on, User $user, bool $new): void
    {
        $s = DB::table('mrp_serials')->where('unit', $unit)->where('serial_no', $serial)->where('spare', false)->first(['serial_no', 'wo_no']);
        if ($s === null) {
            throw ValidationException::withMessages(['serial' => 'Choose a valve serial number.']);
        }
        $exists = DB::table('asm_packing_box_ready')->where('serial_no', $serial)->exists();
        if ($new === $exists) {
            throw ValidationException::withMessages(['serial' => $new ? 'Packing box is already ready for this serial number.' : 'No packing box details for this serial number.']);
        }
        if (! $ready) {
            if ($new) {
                throw ValidationException::withMessages(['ready' => 'Tick packing box ready.']);
            }
            DB::table('asm_packing_box_ready')->where('serial_no', $serial)->delete();

            return;
        }
        $who = $this->employee($by, 'ready_by');
        if ($who === null) {
            throw ValidationException::withMessages(['ready_by' => 'Kindly enter who readied the packing box.']);
        }
        $values = ['ready_by' => $who, 'ready_on' => $this->date($on ?? now(), 'ready_on')->toDateString(), 'updated_by_code' => $this->code($user), 'updated_at' => now()];
        if ($new) {
            DB::table('asm_packing_box_ready')->insert($values + ['unit' => $unit, 'wo_no' => $s->wo_no, 'serial_no' => $serial, 'created_at' => now()]);
        } else {
            DB::table('asm_packing_box_ready')->where('serial_no', $serial)->update($values);
        }
    }

    /**
     * Date assembly was completed (desktop "Assembly completed date"): the valve calibration date of the running card, or the
     * valve painting date when that is later. Null until the card has its calibration and the WIP details their valve painting
     * (or painting marked not applicable).
     */
    public function completedOn(?string $serial): ?Carbon
    {
        if ($serial === null) {
            return null;
        }
        $calib = DB::table('asm_running_cards')->where('serial_no', $serial)->whereNotNull('valve_calibration_by')->value('valve_calibration_on');
        $w = DB::table('asm_wip_details')->where('serial_no', $serial)->first(['valve_paint_na', 'valve_paint_by', 'valve_paint_on']);
        if ($calib === null || $w === null) {
            return null;
        }
        $calib = Carbon::parse($calib)->startOfDay();
        if (! $w->valve_paint_na && $w->valve_paint_by) {
            return $calib->max(Carbon::parse($w->valve_paint_on)->startOfDay());
        }

        return $w->valve_paint_na && ! $w->valve_paint_by ? $calib : null;
    }

    /** Employees for the pickers: code => "name (code)". */
    public function employees(): Collection
    {
        // the employee master (as the desktop's employee list), plus logins with an employee code
        return DB::table('employees')->where('resigned', false)->get(['empcode', 'name'])
            ->concat(DB::table('users')->whereNotNull('empcode')->where('empcode', '<>', '')->get(['empcode', 'name']))
            ->unique('empcode')->sortBy('name')
            ->mapWithKeys(fn ($u) => [$u->empcode => "{$u->name} ({$u->empcode})"]);
    }

    private function text(mixed $v, int $max): string
    {
        return mb_substr(trim((string) $v), 0, $max);
    }

    private function employee(?string $code, string $field): ?string
    {
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }
        // resigned employees stay valid: older sign-offs keep their names when a card is saved again
        if (! DB::table('employees')->where('empcode', $code)->exists() && ! DB::table('users')->where('empcode', $code)->exists()) {
            throw ValidationException::withMessages([$field => "Unknown employee {$code}."]);
        }

        return $code;
    }

    private function date(mixed $value, string $field): Carbon
    {
        try {
            $on = Carbon::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'Kindly enter a valid date.']);
        }
        if ($on->gt(now()->endOfDay())) {
            throw ValidationException::withMessages([$field => 'Date is later than today. Kindly check.']);
        }

        return $on;
    }
}

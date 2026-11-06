<?php

namespace Modules\Ppc\Services;

use App\Support\NumberingService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Stores\Services\StockService;

/**
 * Production orders (desktop AssemblyOrder, PPC_Trans_AOMaster): the steps of one serial's build, one order per AO type.
 * Lead days come from the activity masters by valve size; painting orders need a Paint Index.
 */
class AssemblyOrderService
{
    public function __construct(private NumberingService $numbers, private StockService $stock) {}

    /** Released BOM, live serial, valve not spare, kit not fully issued, no order of this type yet. */
    private function eligible(int $unit, string $type): Builder
    {
        return DB::table('mrp_serials as m')->join('bom_assemblies as b', 'b.bom_no', '=', 'm.bom_no')->where('b.stage', 'live')->where('m.unit', $unit)->where('m.spare', false)->whereNotIn('m.status', [4, 10])
            ->whereRaw('m.qty - m.issued_qty > 0')->where('m.wo_no', 'not like', 'PLN%')->where('m.wo_no', 'not like', 'DES%')->where('m.wo_no', 'not like', 'STK%')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ppc_assembly_orders as a')->whereColumn('a.serial_no', 'm.serial_no')->whereColumn('a.wo_no', 'm.wo_no')->where('a.ao_type', $type));
    }

    /** @return list<string> */
    public function workOrders(int $unit, string $type, string $term = ''): array
    {
        return $this->eligible($unit, $type)->when($term !== '', fn ($q) => $q->where('m.wo_no', 'like', "%{$term}%"))->distinct()->orderBy('m.wo_no')->limit(50)->pluck('m.wo_no')->all();
    }

    /** @return list<array{serial_no: string, size: ?string, tag_no: ?string}> */
    public function serials(int $unit, string $type, string $wo): array
    {
        return $this->eligible($unit, $type)->where('m.wo_no', $wo)->orderBy('m.serial_no')->get(['m.serial_no', 'm.tag_no'])
            ->map(fn ($s) => ['serial_no' => $s->serial_no, 'size' => $this->size($s->serial_no), 'tag_no' => $s->tag_no])->all();
    }

    /** Valve size of a serial: the web work order, or the old spec sheet. */
    public function size(string $serial): ?string
    {
        $size = DB::table('work_order_lines')->where('serial_no', $serial)->value('valve_size') ?? DB::table('ppc_serial_specs')->where('serial_no', $serial)->value('valve_size');
        $size = trim(str_replace('"', '', (string) $size));

        return is_numeric($size) ? $size : null;
    }

    /** Lead day column for a size. The desktop bands are 1 to 4, 6 to 14 and 16 and above. */
    public function band(string $size): string
    {
        return match (true) {
            (float) $size <= 4 => 'inch1to4',
            (float) $size < 16 => 'inch6to14',
            default => 'inch16up',
        };
    }

    /** The BOM's actuator, when it is a standard one. */
    private function actuator(string $serial): ?object
    {
        $bom = DB::table('mrp_serials')->where('serial_no', $serial)->value('bom_no');

        return $bom === null ? null : DB::table('bom_assembly_lines as l')->join('ppc_actuator_parts as a', 'a.part_number', '=', 'l.part_number')->where('l.bom_no', $bom)->first(['a.part_number', 'a.act_size', 'a.travel']);
    }

    /**
     * Desktop freeze: one size band per order, and actuator work on a special actuator is raised for one serial with its size chosen.
     *
     * @param  list<string>  $serials
     * @return string the lead day band
     */
    public function check(string $type, array $serials, string $stdCol): string
    {
        if ($serials === []) {
            throw ValidationException::withMessages(['serials' => 'Kindly select atleast one serial number.']);
        }
        $bands = [];
        foreach ($serials as $serial) {
            $size = $this->size($serial);
            if ($size === null) {
                throw ValidationException::withMessages(['serials' => "The valve size of {$serial} is not known."]);
            }
            $bands[$this->band($size)] = true;
        }
        if (count($bands) > 1) {
            throw ValidationException::withMessages(['serials' => 'Serial numbers valve size should be in between (1 to 4) or (6 to 14) or (16 and above).']);
        }
        if (in_array($type, config('fcc_ppc.actuator_types'), true)) {
            foreach ($serials as $serial) {
                if ($this->actuator($serial) === null) {
                    if (count($serials) > 1) {
                        throw ValidationException::withMessages(['serials' => "{$serial} has a special actuator. Kindly raise a separate order for this serial number."]);
                    }
                    if ($stdCol === '') {
                        throw ValidationException::withMessages(['stdCol' => 'Kindly select the size.']);
                    }
                }
            }
        }

        return array_key_first($bands);
    }

    /** @return list<array<string, mixed>> */
    public function activities(string $type, string $band, bool $levelOneOnly, string $term = ''): array
    {
        return DB::table('ppc_activities as a')->join('ppc_variants as v', fn ($j) => $j->on('v.ao_type', '=', 'a.ao_type')->on('v.code', '=', 'a.variant_code'))->join('ppc_activity_leaddays as d', 'd.code', '=', 'a.code')
            ->where('a.ao_type', $type)->when($levelOneOnly, fn ($q) => $q->where('a.level', 1))->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('a.code', 'like', "%{$term}%")->orWhere('a.description', 'like', "%{$term}%")))
            ->orderBy('a.code')->get(['a.code', 'a.description', 'v.description as variant', 'a.ref_docs', "d.{$band} as lead_days"])
            ->map(fn ($a) => ['code' => $a->code, 'description' => $a->description, 'variant' => $a->variant, 'ref_docs' => $a->ref_docs, 'lead_days' => (float) $a->lead_days, 'witness' => 'NA'])->all();
    }

    /** Desktop number: AO, financial year of the open stock month, unit, running number. */
    private function number(int $unit): string
    {
        $open = $this->stock->openMonth($unit);
        $yy = $open->copy()->subMonths(3)->format('y');
        $prefix = "AO{$yy}{$unit}";
        $used = DB::table('ppc_assembly_orders')->where('ao_no', 'like', "{$prefix}%")->pluck('ao_no')->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0;
        $this->numbers->ensure("ppc.ao.{$yy}", $unit, $used + 1, 5, $prefix);

        return $this->numbers->next("ppc.ao.{$yy}", $unit);
    }

    /**
     * One order per serial, all with the same steps.
     *
     * @param  list<string>  $serials
     * @param  list<array<string, mixed>>  $lines  code, witness, lead_days
     * @return list<string> the order numbers
     */
    public function raise(int $unit, string $type, string $wo, array $serials, array $lines, string $notes, string $stdCol, ?string $by): array
    {
        $this->check($type, $serials, $stdCol);
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Invalid activity list.']);
        }
        $codes = array_column($lines, 'code');
        if (count($codes) !== count(array_unique($codes))) {
            throw ValidationException::withMessages(['lines' => 'Duplicate activity code not allowed.']);
        }
        foreach (array_values($lines) as $i => $l) {
            if (! in_array($l['witness'] ?? '', config('fcc_ppc.witness'), true)) {
                throw ValidationException::withMessages(['lines' => 'Kindly select witness for all activities.']);
            }
            if (! is_numeric($l['lead_days'] ?? null) || (float) $l['lead_days'] < 0) {
                throw ValidationException::withMessages(["lines.{$i}.lead_days" => 'Invalid lead days.']);
            }
        }
        $total = round(array_sum(array_map(fn ($l) => (float) $l['lead_days'], $lines)), 2);

        return DB::transaction(function () use ($unit, $type, $wo, $serials, $lines, $notes, $stdCol, $by, $total) {
            $numbers = [];
            foreach ($serials as $serial) {
                if (DB::table('ppc_assembly_orders')->where('ao_type', $type)->where('wo_no', $wo)->where('serial_no', $serial)->exists()) {
                    throw ValidationException::withMessages(['serials' => "{$serial} already has this order."]);
                }
                $coating = null;
                if (in_array($type, config('fcc_ppc.painting_types'), true)) {
                    $coating = DB::table('ppc_paint_index')->where('wo_no', $wo)->where('serial_no', $serial)->where('ao_type', $type)->value('coating_code');
                    if ($coating === null) {
                        throw ValidationException::withMessages(['serials' => "Paint Index is not available for this serial number: {$serial}."]);
                    }
                }
                $no = $this->number($unit);
                $id = DB::table('ppc_assembly_orders')->insertGetId(['unit' => $unit, 'ao_no' => $no, 'ao_type' => $type, 'ao_date' => now()->toDateString(), 'wo_no' => $wo, 'serial_no' => $serial, 'total_lead_days' => $total,
                    'status' => '0', 'std_time_col' => $stdCol ?: null, 'coating_code' => $coating, 'notes' => trim($notes) ?: null, 'raised_by_code' => $by, 'created_at' => now(), 'updated_at' => now()]);
                foreach (array_values($lines) as $i => $l) {
                    DB::table('ppc_assembly_order_lines')->insert(['order_id' => $id, 'seq' => ($i + 1) * 10, 'activity_code' => $l['code'], 'witness' => $l['witness'], 'lead_days' => (float) $l['lead_days']]);
                }
                $numbers[] = $no;
            }

            return $numbers;
        });
    }

    /** The standard time column of an order: valve size, actuator size, or what was chosen when it was raised. @return array{0: string, 1: ?string} table kind and column */
    public function stdColumn(object $order): array
    {
        if (in_array($order->ao_type, ['4', '5', '6'], true)) {
            $size = (float) $this->size($order->serial_no);

            return ['valve', match (true) {
                $size <= 0 => null,
                $size <= 2 => 'Inch1_2',
                $size <= 4 => 'Inch3_4',
                $size <= 8 => 'Inch6_8',
                $size <= 12 => 'Inch10_12',
                $size <= 16 => 'Inch14_16',
                default => 'Inch18_24',
            }];
        }
        if ($order->ao_type === '3') {
            return ['accessory', in_array($order->std_time_col, config('fcc_ppc.std_columns.accessory'), true) ? $order->std_time_col : null];
        }
        $actuator = $this->actuator($order->serial_no);
        $column = $actuator?->act_size === 'C' && (float) $actuator->travel > 2.5 ? 'CE' : ($actuator->act_size ?? $order->std_time_col);

        return ['actuator', in_array($column, config('fcc_ppc.std_columns.actuator'), true) ? $column : null];
    }

    /** What the printed order shows. @return array<string, mixed> */
    public function printData(object $order): array
    {
        [$kind, $column] = $this->stdColumn($order);
        $times = $column === null ? collect() : DB::table("ppc_std_times_{$kind}")->pluck($column, 'code');
        $lines = DB::table('ppc_assembly_order_lines as l')->leftJoin('ppc_activities as a', 'a.code', '=', 'l.activity_code')->leftJoin('ppc_variants as v', fn ($j) => $j->on('v.ao_type', '=', 'a.ao_type')->on('v.code', '=', 'a.variant_code'))
            ->where('l.order_id', $order->id)->orderBy('l.seq')->get(['l.seq', 'l.activity_code', 'l.witness', 'l.lead_days', 'a.description', 'a.ref_docs', 'v.description as variant'])
            ->map(function ($l) use ($times) {
                $l->std_time = $times[$l->activity_code] ?? null;

                return $l;
            });
        $coats = $this->coats($order->coating_code);
        $actuatorPart = $this->actuator($order->serial_no)?->part_number;
        $description = in_array($order->ao_type, ['1', '3'], true) && $actuatorPart ? DB::table('bom_part_numbers')->where('part_number', $actuatorPart)->value('description') : null;

        return [
            'type' => DB::table('ppc_ao_types')->where('code', $order->ao_type)->value('description'),
            'status' => DB::table('ppc_ao_statuses')->where('code', $order->status)->value('description'),
            'flow' => config("fcc_ppc.flow.{$order->ao_type}") ?? ['-', '-'],
            'description' => $description ?? DB::table('ppc_serial_specs')->where('serial_no', $order->serial_no)->value('description') ?? DB::table('work_order_lines')->where('serial_no', $order->serial_no)->value('description'),
            'lines' => $lines, 'coats' => in_array($order->ao_type, config('fcc_ppc.painting_types'), true) ? $coats : collect(),
            'colour' => $order->ao_type === '3' ? $this->actuatorColour($order) : null,
            'equipment' => in_array($order->ao_type, ['4', '5'], true) ? DB::table('ppc_test_equipment as e')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'e.part_number')->where('e.ao_type', $order->ao_type)->get(['e.part_number', 'p.description']) : collect(),
        ];
    }

    /** The coats of a coating system, with wet film thickness = 100 x DFT / volume of solids. */
    private function coats(?string $coating): Collection
    {
        if ($coating === null) {
            return collect();
        }

        return DB::table('ppc_coating_systems as c')->leftJoin('ppc_paints as p', 'p.code', '=', 'c.paint_part')->leftJoin('ppc_colour_shades as s', 's.code', '=', 'c.colour_code')->where('c.code', $coating)->orderBy('c.coat_seq')
            ->get(['c.code', 'c.coat_seq', 'c.paint_part', 'c.coats', 'c.dft', 'p.description as product', 'p.vol_solids', 'p.curing_period', 'p.thinner_part', 'p.pot_life', 'p.mixing_ratio', 's.description as colour'])
            ->map(function ($c) {
                $c->wft = (float) $c->vol_solids > 0 ? round(100 * (float) $c->dft / (float) $c->vol_solids, 1) : null;

                return $c;
            });
    }

    /** Desktop: the colour of the last coat of the serial's actuator painting. */
    private function actuatorColour(object $order): ?string
    {
        $coating = DB::table('ppc_paint_index')->where('wo_no', $order->wo_no)->where('serial_no', $order->serial_no)->where('ao_type', '2')->value('coating_code');

        return $this->coats($coating)->last()?->colour;
    }
}

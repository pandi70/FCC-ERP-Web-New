<?php

namespace Modules\Mrp\Services;

use Illuminate\Support\Facades\DB;

/**
 * The MRP run (desktop 05.MRP DynamicScheduling + GenerateShortageReport + indent process).
 *
 * Demand from live serials is taken in assembly-date order. Each need is met from stock, then goods under inspection,
 * then open POs, in that order; what is left is "to order". A made part short of cover explodes into its tree, so its
 * children are only needed for the quantity that cannot be covered at the top. Indents are the net result per part.
 * The old program built indents up day by day with hold, cancel and amend adjustments; here each run recalculates them.
 */
class MrpRunner
{
    private const MAX_DEPTH = 8;

    /** Part numbers left out of cover, as in the old Refschedule. */
    private const NOT_PLANNED = ['TOOLING', 'CAPITAL', 'INST'];

    /** @var array<string, float> running free stock */
    private array $stock = [];

    /** @var array<string, list<array{type: int, code: string, qty: float}>> open cover per part, in use order */
    private array $cover = [];

    /** @var array<string, list<object>> */
    private array $trees = [];

    /** @var array<string, list<object>> */
    private array $clusters = [];

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    /** @var array<string, array{demand: float, type: ?string, lead: int, need_by: ?string}> */
    private array $parts = [];

    public function run(int $unit, ?string $by = null): object
    {
        $id = DB::table('mrp_runs')->insertGetId(['unit' => $unit, 'started_at' => now(), 'run_by' => $by, 'created_at' => now(), 'updated_at' => now()]);
        $this->load($unit);
        $start = $this->stock;
        $coverStart = [$this->coverTotals(0), $this->coverTotals(1)];

        $demands = $this->demands($unit);
        foreach ($demands as $d) {
            $this->allocate($d, $d['part'], $d['need'], $d['type'], $d['lead'], $d['tree'], 0);
        }
        [$indents, $total] = $this->indents($unit, $id, $start, $coverStart);

        DB::transaction(function () use ($unit, $id, $indents, $total, $demands) {
            // A newly released BOM has its indents raised now: the serial may get its assembly order from here on
            // (VB6 CreateIndentsMain ReleaseIndentsMain -> UpdateWODetailsStatus sets oldSstatus = 2).
            DB::table('mrp_serials')->where('unit', $unit)->whereIn('serial_no', array_unique(array_column($demands, 'serial')))
                ->where('status', 2)->whereNotIn('old_status', [2, 3, 5, 6, 10])->update(['old_status' => 2, 'updated_at' => now()]);
            DB::table('mrp_shortages')->where('unit', $unit)->delete();
            DB::table('mrp_indents')->where('unit', $unit)->delete();
            foreach (array_chunk(array_map(fn ($r) => $r + ['unit' => $unit, 'run_id' => $id], $this->rows), 500) as $chunk) {
                DB::table('mrp_shortages')->insert($chunk);
            }
            foreach (array_chunk($indents, 500) as $chunk) {
                DB::table('mrp_indents')->insert($chunk);
            }
            DB::table('mrp_runs')->where('id', $id)->update(['finished_at' => now(), 'serials' => count(array_unique(array_column($this->rows, 'serial_no'))), 'shortage_rows' => count($this->rows),
                'indent_parts' => count($indents), 'to_order_qty' => $total, 'updated_at' => now()]);
        });

        return DB::table('mrp_runs')->find($id);
    }

    private function load(int $unit): void
    {
        $this->stock = DB::table('str_stock')->where('unit', $unit)->pluck('on_hand', 'part_number')->map(fn ($q) => (float) $q)->all();
        $this->rows = $this->parts = $this->cover = [];

        // Under inspection: all of a GRN waiting for QA, afterwards what sits in quarantine or rework
        $shopPos = DB::table('pur_orders')->whereNotNull('shop_order_no')->pluck('po_no');
        $grns = DB::table('str_grn_lines as l')->join('str_grns as g', 'g.id', '=', 'l.grn_id')->where('g.unit', $unit)->whereNotIn('g.po_no', $shopPos)->where('g.grn_date', '>=', now()->subYear()->toDateString())
            ->whereNotIn('g.po_type', [1, 6, 7, 8])->orderBy('g.grn_date')->orderBy('l.id')->get(['g.grn_no', 'g.status', 'l.part_number', 'l.qty_received', 'l.qty_quarantine', 'l.qty_rework']);
        foreach ($grns as $g) {
            $qty = (int) $g->status === 0 ? (float) $g->qty_received : (float) $g->qty_quarantine + (float) $g->qty_rework;
            if ($qty > 0 && $this->planned($g->part_number)) {
                $this->cover[$g->part_number][] = ['type' => 0, 'code' => $g->grn_no, 'qty' => $qty];
            }
        }

        // On order: open PO balances, earliest supplier date first. Sub-contract POs count once their DCs are in the web ERP.
        $pos = DB::table('pur_order_lines as l')->join('pur_orders as o', 'o.id', '=', 'l.order_id')->where('o.unit', $unit)->where('o.status', 'open')
            ->whereNotIn('o.po_type', [2, 5, 6, 7])->where('o.po_date', '>=', now()->subYear()->toDateString())->whereColumn('l.received_qty', '<', 'l.qty')
            ->orderByRaw('COALESCE(l.supplier_date, l.due_date)')->orderBy('o.po_no')->get(['o.po_no', 'l.line_no', 'l.part_number', 'l.qty', 'l.received_qty']);
        foreach ($pos as $p) {
            if ($this->planned($p->part_number)) {
                $this->cover[$p->part_number][] = ['type' => 1, 'code' => "{$p->po_no}/{$p->line_no}", 'qty' => (float) $p->qty - (float) $p->received_qty];
            }
        }

        // Finished parts due back on sub-contract DCs
        $sent = DB::table('str_dc_lines as d')->join('str_dcs as c', 'c.id', '=', 'd.dc_id')->where('c.unit', $unit)->where('c.dc_type', 'subcontract')->where(fn ($q) => $q->whereNull('c.po_no')->orWhereNotIn('c.po_no', $shopPos))->orderBy('c.dc_date')
            ->get(['c.dc_no', 'd.output_part', 'd.qty', 'd.returned_qty', 'd.input_per_output', 'd.grn_qty']);
        foreach ($sent as $s) {
            $part = (string) $s->output_part;
            $qty = ((float) $s->qty - (float) $s->returned_qty) / ((float) $s->input_per_output ?: 1.0) - (float) $s->grn_qty;
            if ($qty > 0 && $part !== '' && $this->planned($part)) {
                $this->cover[$part][] = ['type' => 1, 'code' => $s->dc_no, 'qty' => $qty];
            }
        }

        // As the old MRP: goods on returnable DCs raised in the last year, and line rejections still to come back, count as on order
        $yearAgo = now()->subYear()->toDateString();
        $out = DB::table('str_dc_lines as d')->join('str_dcs as c', 'c.id', '=', 'd.dc_id')->where('c.unit', $unit)->where('c.dc_type', 'returnable')->where('c.dc_date', '>=', $yearAgo)->whereColumn('d.qty', '>', 'd.returned_qty')->orderBy('c.dc_date')
            ->get(['c.dc_no', 'd.part_number', 'd.qty', 'd.returned_qty']);
        foreach ($out as $s) {
            if ($this->planned($s->part_number)) {
                $this->cover[$s->part_number][] = ['type' => 1, 'code' => $s->dc_no, 'qty' => (float) $s->qty - (float) $s->returned_qty];
            }
        }
        // Goods in Quality's hands (old RetDCArefschedule and SRN rows), and what shop orders will still make
        $held = DB::table('str_dc_return_lines as r')->join('str_dc_returns as t', 't.id', '=', 'r.dc_return_id')->join('str_dc_lines as d', 'd.id', '=', 'r.dc_line_id')->where('t.unit', $unit)->where('t.needs_qa', true)->whereNull('t.qa_on')->where('t.ret_date', '>=', $yearAgo)->get(['t.ret_no', 'd.part_number', 'r.qty']);
        foreach ($held as $h) {
            if ($this->planned($h->part_number)) {
                $this->cover[$h->part_number][] = ['type' => 0, 'code' => $h->ret_no, 'qty' => (float) $h->qty];
            }
        }
        foreach (DB::table('ms_srns')->where('unit', $unit)->where('store_received', false)->where('srn_date', '>=', $yearAgo)->get() as $s) {
            $qty = (float) $s->raised_qty - (float) $s->return_qty;
            if ($qty > 0 && $this->planned($s->part_number)) {
                $this->cover[$s->part_number][] = ['type' => 0, 'code' => $s->srn_no, 'qty' => $qty];
            }
        }
        $made = DB::table('ms_srns')->groupBy('order_no')->selectRaw('order_no, SUM(raised_qty - return_qty) as qty')->pluck('qty', 'order_no');
        foreach (DB::table('ms_shop_orders')->where('unit', $unit)->whereNull('cancel_by_code')->orderBy('order_date')->get() as $o) {
            $qty = (float) $o->qty - (float) $o->can_qty - (float) $o->crn_qty - (float) $o->grn_rej_qty - (float) ($made[$o->order_no] ?? 0);
            if ($qty > 0 && $this->planned($o->part_number)) {
                $this->cover[$o->part_number][] = ['type' => 1, 'code' => $o->order_no, 'qty' => $qty];
            }
        }
        $rejected = DB::table('str_line_rejections')->where('unit', $unit)->where('lr_date', '>=', $yearAgo)->orderBy('lr_date')->get();
        foreach ($rejected as $r) {
            $qty = (float) $r->qty - (float) $r->qty_scrap - (float) $r->qty_nrdc - (float) $r->qty_use_as_is - (float) $r->rework_entered - (float) $r->dc_return_entered;
            if ($qty > 0 && $this->planned($r->part_number)) {
                $this->cover[$r->part_number][] = ['type' => 1, 'code' => $r->lr_no, 'qty' => $qty];
            }
        }

        $this->trees = DB::table('bom_tree_items')->where('qty', '>', 0)->whereColumn('child_part_number', '!=', 'parent_part_number')->orderBy('order_by')
            ->get(['tree_no', 'parent_part_number', 'child_part_number', 'qty', 'part_type', 'lead_days'])->groupBy('parent_part_number')->map(fn ($g) => $g->all())->all();
        $this->clusters = DB::table('bom_cluster_items')->where('qty', '>', 0)->whereColumn('child_part_number', '!=', 'parent_part_number')->orderBy('order_by')
            ->get(['cluster_no', 'parent_part_number', 'child_part_number', 'qty', 'part_type', 'lead_days'])->groupBy('parent_part_number')->map(fn ($g) => $g->all())->all();
    }

    private function planned(string $part): bool
    {
        foreach (self::NOT_PLANNED as $prefix) {
            if (str_starts_with($part, $prefix)) {
                return false;
            }
        }

        return true;
    }

    /** Open cover per part: type 0 under inspection, 1 on order. @return array<string, float> */
    private function coverTotals(int $type): array
    {
        return array_map(fn ($list) => array_sum(array_map(fn ($c) => $c['type'] === $type ? $c['qty'] : 0, $list)), $this->cover);
    }

    /**
     * Live needs in priority order. A serial counts when its BOM is released and planned and it is not on hold, cancelled or
     * fully issued (the four status combinations of the old query).
     *
     * @return list<array<string, mixed>>
     */
    private function demands(int $unit): array
    {
        [$from, $to] = $this->window($unit);
        $inWindow = fn (?string $date) => $date !== null && $from !== null && $date >= $from && $date <= $to;
        $stockOrder = fn (string $wo) => str_ends_with($wo, 'ST');

        // The released BOM of a serial is found by serial: the WO may already point at a newer draft revision
        $serials = DB::table('mrp_serials as s')->join('bom_assemblies as b', 'b.serial_no', '=', 's.serial_no')->where('s.unit', $unit)->where('s.hold_status', 'R')->where('s.manufacture_status', 'Manufactured')
            ->whereColumn('s.qty', '>', 's.issued_qty')->where('b.status', 2)->whereNotNull('b.planned_delivery')->whereNotNull('b.planned_by')
            ->get(['s.wo_no', 's.serial_no', 'b.bom_no', 's.qty', 's.fg_to_component_qty', 's.assembly_date', 's.status', 's.old_status', 'b.process_status'])
            ->filter(fn ($s) => self::live((int) $s->status, (int) $s->old_status, (int) $s->process_status) && ! in_array(substr($s->wo_no, -2), ['PL', 'DE'], true)
                && ($stockOrder($s->wo_no) || $inWindow($s->assembly_date)));

        $lines = DB::table('bom_assembly_lines')->whereIn('bom_no', $serials->pluck('bom_no'))->where('qty', '>', 0)->orderBy('sno')->get()->groupBy('bom_no');
        $clusters = DB::table('bom_assembly_cluster_lines')->whereIn('bom_no', $serials->pluck('bom_no'))->where('qty', '>', 0)->get()->groupBy(fn ($c) => $c->bom_no.'|'.$c->cluster_no);

        // What was already issued to a serial is out of stock, so it is not needed again
        $issued = DB::table('str_issue_orders as o')->join('str_issue_order_lines as l', 'l.iss_no', '=', 'o.iss_no')->where('o.system_generated', true)->where('o.completed', '!=', 5)->where('l.qty_issued', '>', 0)->whereIn('o.serial_no', $serials->pluck('serial_no'))
            ->get(['o.serial_no', 'l.part_number', 'l.qty_issued'])->groupBy(fn ($r) => $r->serial_no.'|'.$r->part_number)->map(fn ($g) => $g->sum(fn ($r) => (float) $r->qty_issued))->all();

        $out = [];
        foreach ($serials as $s) {
            $units = (float) $s->qty - (float) $s->fg_to_component_qty;
            // Stock orders beyond the planned dates raise indents but stay off the shortage report, as in the old run
            $base = ['wo' => $s->wo_no, 'serial' => $s->serial_no, 'bom' => $s->bom_no, 'misc' => null, 'date' => $stockOrder($s->wo_no) ? now()->addMonths(7)->toDateString() : $s->assembly_date,
                'indent_only' => $stockOrder($s->wo_no) && ! $inWindow(now()->addMonth()->toDateString())];
            foreach ($lines[$s->bom_no] ?? [] as $l) {
                if ($l->part_type === 'X') {
                    foreach ($clusters[$s->bom_no.'|'.$l->part_name] ?? [] as $c) {
                        if ($c->part_type !== 'X') {
                            $out[] = $base + ['part' => $c->part_number, 'need' => $units * (float) $l->qty * (float) $c->qty, 'type' => $c->part_type, 'lead' => (int) $c->lead_days, 'tree' => $c->tree_no];
                        }
                    }
                } else {
                    $out[] = $base + ['part' => $l->part_number, 'need' => $units * (float) $l->qty, 'type' => $l->part_type, 'lead' => (int) $l->lead_days, 'tree' => $l->part_name];
                }
            }
        }

        // Miscellaneous assembly orders raised by hand
        $live = DB::table('mrp_serials')->where('unit', $unit)->whereNotIn('status', [4, 10])->get(['serial_no', 'wo_no', 'bom_no', 'assembly_date'])->keyBy('serial_no');
        $misc = DB::table('str_issue_orders as o')->join('str_issue_order_lines as l', 'l.iss_no', '=', 'o.iss_no')->where('o.unit', $unit)->where('o.system_generated', false)->where('o.status', '!=', 1)
            ->whereRaw('l.qty_required - l.qty_issued - l.qty_rejected > 0')->get(['o.iss_no', 'o.serial_no', 'l.part_number', 'l.qty_required', 'l.qty_issued', 'l.qty_rejected']);
        foreach ($misc as $m) {
            if (($s = $live[$m->serial_no] ?? null) !== null && ! in_array(substr($s->wo_no, -2), ['PL', 'DE'], true)) {
                $out[] = ['wo' => $s->wo_no, 'serial' => $s->serial_no, 'bom' => $s->bom_no, 'misc' => $m->iss_no, 'date' => $s->assembly_date, 'part' => $m->part_number,
                    'need' => (float) $m->qty_required - (float) $m->qty_issued - (float) $m->qty_rejected, 'type' => isset($this->trees[$m->part_number]) ? 'M' : 'P', 'lead' => 0, 'tree' => null];
            }
        }

        // Approved resource requirements
        $requirements = DB::table('mrp_resource_requirements')->where('unit', $unit)->where('status', 4)->whereColumn('qty', '>', 'received_qty')->get();
        foreach ($requirements as $r) {
            if ($inWindow($r->required_on) && ! in_array(substr($r->wo_no, -2), ['PL', 'DE'], true)) {
                $out[] = ['wo' => $r->wo_no, 'serial' => $r->serial_no, 'bom' => $r->serial_no, 'misc' => null, 'date' => $r->required_on, 'part' => $r->part_number,
                    'need' => (float) $r->qty - (float) $r->received_qty, 'type' => $r->part_type ?: (isset($this->trees[$r->part_number]) ? 'M' : 'P'), 'lead' => 0, 'tree' => $r->part_name];
            }
        }

        foreach ($out as $i => $d) {
            $key = $d['serial'].'|'.$d['part'];
            if ($d['misc'] === null && ($issued[$key] ?? 0) > 0) {
                $used = min($d['need'], $issued[$key]);
                $out[$i]['need'] -= $used;
                $issued[$key] -= $used;
            }
        }

        usort($out, fn ($a, $b) => [$a['date'] ?? '9999', $a['serial'], $a['bom'], $a['part']] <=> [$b['date'] ?? '9999', $b['serial'], $b['bom'], $b['part']]);

        return $out;
    }

    /** Dates demand is planned for: the earliest to the latest live assembly date, at most 8 months ahead (desktop getassemblydates). @return array{0: ?string, 1: ?string} */
    private function window(int $unit): array
    {
        $dates = DB::table('mrp_serials as s')->join('bom_assemblies as b', 'b.serial_no', '=', 's.serial_no')->where('s.unit', $unit)->where('b.status', 2)->whereColumn('s.qty', '>', 's.issued_qty')->whereNotNull('s.assembly_date')
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereColumn('b.bom_no', 's.bom_no')->whereIn('b.process_status', [2, 5])->whereNotIn('s.status', [4, 10]))
                ->orWhere(fn ($w) => $w->whereIn('b.process_status', [3, 5, 6])->where('s.status', 5)->whereIn('s.old_status', [2, 3, 6])))
            ->selectRaw('MIN(s.assembly_date) as low, MAX(s.assembly_date) as high')->first();
        $cap = now()->addMonths(8)->toDateString();

        return [$dates->low, $dates->high === null ? null : min($dates->high, $cap)];
    }

    public static function live(int $status, int $old, int $process): bool
    {
        return (in_array($process, [3, 5, 6], true) && $status === 5 && in_array($old, [2, 5, 6], true))
            || (in_array($process, [3, 5, 6], true) && $status === 2 && $old === 0)
            || ($process === 0 && $status === 5 && $old === 2)
            || (in_array($process, [2, 5], true) && ! in_array($status, [4, 10], true) && $old !== 10);
    }

    /** Meet one need and, for a made part still short, what its children must supply. */
    private function allocate(array $d, string $part, float $need, ?string $type, int $lead, ?string $tree, int $level): void
    {
        if ($need <= 0 || $level > self::MAX_DEPTH) {
            return;
        }
        if (isset($this->clusters[$part]) && ! isset($this->trees[$part])) { // a cluster stands for its items
            foreach ($this->clusters[$part] as $c) {
                $this->allocate($d, $c->child_part_number, $need * (float) $c->qty, $c->part_type, (int) $c->lead_days, $c->cluster_no, $level);
            }

            return;
        }
        $free = max(0, $this->stock[$part] ?? 0);
        $allocated = min($free, $need);
        $this->stock[$part] = ($this->stock[$part] ?? 0) - $allocated;
        $short = round($need - $allocated, 3);

        [$inspection, $ordered, $refs] = [0.0, 0.0, []];
        $left = $short;
        foreach ($this->cover[$part] ?? [] as $i => $c) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, $c['qty']);
            if ($take <= 0) {
                continue;
            }
            $this->cover[$part][$i]['qty'] -= $take;
            $left = round($left - $take, 3);
            $c['type'] === 0 ? $inspection += $take : $ordered += $take;
            $refs[] = $c['code'].' x '.rtrim(rtrim(number_format($take, 3, '.', ''), '0'), '.');
        }

        if ($d['indent_only'] ?? false) {
            // counted below for indents only
        } else {
            $this->rows[] = ['wo_no' => $d['wo'], 'serial_no' => $d['serial'], 'bom_no' => $d['bom'], 'misc_order' => $d['misc'], 'part_number' => $part, 'part_type' => $type, 'tree_no' => $tree ? mb_substr($tree, 0, 40) : null,
                'level' => $level, 'lead_days' => $lead, 'plan_date' => $d['date'], 'required' => round($need, 3), 'allocated' => round($allocated, 3), 'shortage' => $short, 'inspection_qty' => round($inspection, 3),
                'ordered_qty' => round($ordered, 3), 'to_order' => $left, 'references' => $refs === [] ? null : mb_substr(implode(', ', $refs), 0, 300)];
        }

        $p = $this->parts[$part] ?? ['demand' => 0.0, 'type' => $type, 'lead' => $lead, 'need_by' => $d['date']];
        $p['demand'] += $need;
        $p['need_by'] = min($p['need_by'] ?? '9999', $d['date'] ?? '9999');
        $this->parts[$part] = $p;

        if ($left > 0 && isset($this->trees[$part]) && ($level > 0 || in_array($type, ['M', 'A'], true))) {
            foreach ($this->trees[$part] as $t) {
                $this->allocate($d, $t->child_part_number, $left * (float) $t->qty, $t->part_type, (int) $t->lead_days, $t->tree_no, $level + 1);
            }
        }
    }

    /**
     * Net requirement per part: demand + reorder level - stock - under inspection - on order.
     * Demand here only counts children for what their parent cannot cover, as the shortages do.
     *
     * @return array{0: list<array<string, mixed>>, 1: float}
     */
    private function indents(int $unit, int $runId, array $stock, array $cover): array
    {
        $reorder = DB::table('bom_part_numbers')->where('safety_stock', '>', 0)->pluck('safety_stock', 'part_number')->map(fn ($q) => (float) $q)->all();
        $leads = DB::table('pur_lead_times')->pluck('lead_days', 'part_number');
        $byType = [];
        foreach (array_keys($this->parts + $reorder) as $part) {
            $byType[$part] = true;
        }

        $out = [];
        $total = 0.0;
        foreach (array_keys($byType) as $part) {
            $p = $this->parts[$part] ?? ['demand' => 0.0, 'type' => 'P', 'lead' => 0, 'need_by' => null];
            $level = $reorder[$part] ?? 0.0;
            $held = max(0, $stock[$part] ?? 0);
            $inspection = $cover[0][$part] ?? 0.0;
            $ordered = $cover[1][$part] ?? 0.0;
            $qty = round($p['demand'] + $level - $held - $inspection - $ordered, 3);
            if ($qty <= 0.000001) {
                continue;
            }
            $lead = (int) ($leads[$part] ?? $p['lead']);
            $out[] = ['unit' => $unit, 'run_id' => $runId, 'part_number' => $part, 'part_type' => $p['type'], 'demand' => round($p['demand'], 3), 'reorder_level' => $level, 'stock' => $held,
                'inspection_qty' => round($inspection, 3), 'ordered_qty' => round($ordered, 3), 'qty' => $qty, 'lead_days' => $lead, 'need_by' => $p['need_by'] === '9999' ? null : $p['need_by'], 'del_date' => now()->addDays($lead)->toDateString(), 'last_supplier' => null];
            $total += $qty;
        }

        // Last supplier of each part, from its latest PO
        $last = DB::table('pur_order_lines as l')->join('pur_orders as o', 'o.id', '=', 'l.order_id')->join('pur_suppliers as s', 's.id', '=', 'o.supplier_id')->whereIn('l.part_number', array_column($out, 'part_number'))
            ->orderBy('o.po_date')->pluck('s.name', 'l.part_number');
        foreach ($out as $i => $row) {
            $out[$i]['last_supplier'] = isset($last[$row['part_number']]) ? mb_substr($last[$row['part_number']], 0, 120) : null;
        }

        return [$out, round($total, 3)];
    }
}

<?php

namespace Modules\Stores\Services;

use App\Support\UnitContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Stores Reports and Stock Reports (desktop StoresReports, Stockreports). Each returns columns, rows and totals. */
class StoresReportService
{
    /** key => [label, group, filters used, description, state choices] */
    public const REPORTS = [
        'stock' => ['Store stock', 'Stock', ['group', 'part', 'positive', 'state'], 'Balance and value of each part.', ['active' => 'Active parts', 'inactive' => 'In-active / obsolete parts']],
        'on_date' => ['Stock as on date', 'Stock', ['to', 'group', 'part'], 'Balances worked back from the ledger to the date chosen.'],
        'statement' => ['Monthly stock statement', 'Stock', ['month', 'group', 'part'], 'Opening, receipts, issues and closing of a month, with value once the month is value closed.'],
        'non_moving' => ['Non moving stock', 'Stock', ['to', 'months', 'group', 'part'], 'Stock with no receipt or issue in the months chosen. The month end uses 18 months.'],
        'excess' => ['Excess stock', 'Stock', ['group', 'part'], 'Stock above safety stock and the last MRP requirement, with no indent and nothing under inspection.'],
        'inspection' => ['Stock under inspection', 'Stock', ['group', 'part'], 'Goods received and waiting for the GAN.'],
        'grn' => ['GRN receipt', 'Documents', ['from', 'to', 'supplier', 'group', 'part'], 'GRN lines received in the period, with what was accepted.'],
        'issue' => ['Assembly issue', 'Documents', ['from', 'to', 'group', 'part'], 'Parts issued to assembly in the period.'],
        'adjust' => ['Stock accuracy', 'Documents', ['from', 'to', 'group', 'part'], 'Stock added or removed by Inventory Accuracy.'],
        'part_change' => ['Change part number', 'Documents', ['from', 'to', 'part'], 'Part number changes, raised and implemented.'],
        'dc' => ['Delivery challans', 'Documents', ['from', 'to', 'supplier', 'part', 'dc_type', 'state'], 'DC lines with what came back.', ['pending' => 'Pending', 'closed' => 'Fully back']],
        'absorption' => ['DC absorption', 'Documents', ['from', 'to', 'supplier', 'part'], 'How returnable and sub-contract DC quantities were used up: returns and GRNs.'],
        'wip_sc' => ['Sub-contract stock', 'Work in progress', ['month', 'part'], 'Goods out on sub-contract, returnable and rework DCs.'],
        'wip_assembly' => ['Assembly WIP stock', 'Work in progress', ['month', 'part'], 'Parts issued to assembly orders not yet finished.'],
        'wip_shop' => ['Machine shop WIP', 'Work in progress', ['month', 'part'], 'Shop orders issued and not finished, with what is at the sub-contractor.'],
        'quarantine' => ['Sub-contract quarantine', 'Work in progress', ['month', 'part'], 'Sub-contract GRN quantities held in quarantine.'],
    ];

    public function __construct(private MonthEndService $monthEnd, private StockService $stock) {}

    /** @return array<string, array<int, mixed>> */
    public function reports(): array
    {
        return self::REPORTS;
    }

    /** @return array<string, string> month => label, newest first */
    public function months(): array
    {
        $unit = $this->unit();
        $open = $this->stock->openMonth($unit);
        $closed = DB::table('str_month_closings')->where('unit', $unit)->orderByDesc('month')->pluck('month');

        return [$open->toDateString() => $open->format('M Y').' (open)'] + $closed->mapWithKeys(fn ($m) => [Carbon::parse($m)->toDateString() => Carbon::parse($m)->format('M Y')])->all();
    }

    /**
     * @param  array<string, mixed>  $f  filters: from, to, supplier_id, group, part, month, months, dc_type, state, positive
     * @return array{columns: array<string, string>, rows: Collection, totals: array<string, float>, money: list<string>}
     */
    public function run(string $report, array $f): array
    {
        return match ($report) {
            'stock' => $this->stock($f),
            'on_date' => $this->onDate($f),
            'statement' => $this->statement($f),
            'non_moving' => $this->nonMoving($f),
            'excess' => $this->excess($f),
            'inspection' => $this->inspection($f),
            'grn' => $this->grn($f),
            'issue' => $this->issue($f),
            'adjust' => $this->adjust($f),
            'part_change' => $this->partChange($f),
            'dc' => $this->dc($f),
            'absorption' => $this->absorption($f),
            default => $this->register($report, $f),
        };
    }

    private function unit(): int
    {
        return app(UnitContext::class)->id();
    }

    /** Adds description, UOM and part group for the part column given, and the part filters. */
    private function part(Builder $q, string $column, array $f): Builder
    {
        return $q->leftJoin('bom_part_numbers as pn', 'pn.part_number', '=', $column)->leftJoin('pur_part_code_groups as g', 'g.part_code', '=', 'pn.part_code')->leftJoin('pur_part_groups as pg', 'pg.code', '=', 'g.group_code')
            ->when(($f['group'] ?? '') !== '', fn ($w) => $w->where('g.group_code', $f['group']))
            ->when(($f['part'] ?? '') !== '', fn ($w) => $w->where($column, 'like', '%'.$f['part'].'%'));
    }

    private function dates(Builder $q, string $column, array $f): Builder
    {
        return $q->when(($f['from'] ?? '') !== '', fn ($w) => $w->where($column, '>=', $f['from']))->when(($f['to'] ?? '') !== '', fn ($w) => $w->where($column, '<=', $f['to']));
    }

    private function stock(array $f): array
    {
        $rows = $this->part(DB::table('str_stock as s'), 's.part_number', $f)->where('s.unit', $this->unit())
            ->when(($f['positive'] ?? '') === '1', fn ($q) => $q->where('s.on_hand', '>', 0))
            ->when(($f['state'] ?? '') === 'active', fn ($q) => $q->where('pn.part_status', 'A'))
            ->when(($f['state'] ?? '') === 'inactive', fn ($q) => $q->where(fn ($w) => $w->where('pn.part_status', '!=', 'A')->orWhereNull('pn.part_status')))
            ->orderBy('s.part_number')->get(['s.part_number', 'pn.description', 'pn.uom', 'pg.description as part_group', 'pn.part_status', 's.on_hand', 's.unit_value', 's.non_moving'])
            ->map(fn ($r) => ['part' => $r->part_number, 'description' => $r->description, 'group' => $r->part_group, 'uom' => $r->uom, 'status' => $r->part_status, 'qty' => (float) $r->on_hand, 'rate' => (float) $r->unit_value, 'value' => round((float) $r->on_hand * (float) $r->unit_value, 2), 'non_moving' => $r->non_moving ? 'Yes' : '']);

        return $this->result(['part' => 'Part number', 'description' => 'Description', 'group' => 'Part group', 'uom' => 'UOM', 'status' => 'Status', 'qty' => 'Stock', 'rate' => 'Unit value', 'value' => 'Value', 'non_moving' => 'Non moving'], $rows, ['qty', 'value'], ['rate', 'value']);
    }

    private function onDate(array $f): array
    {
        $to = ($f['to'] ?? '') !== '' ? $f['to'] : now()->toDateString();
        $rows = $this->part(DB::table('str_stock_movements as m'), 'm.part_number', $f)->leftJoin('str_stock as s', fn ($j) => $j->on('s.part_number', '=', 'm.part_number')->on('s.unit', '=', 'm.unit'))
            ->where('m.unit', $this->unit())->where('m.moved_on', '<=', $to)->groupBy('m.part_number', 'pn.description', 'pn.uom', 'pg.description', 's.unit_value')->havingRaw('SUM(m.qty_in) - SUM(m.qty_out) <> 0')->orderBy('m.part_number')
            ->selectRaw('m.part_number, pn.description, pn.uom, pg.description as part_group, s.unit_value, SUM(m.qty_in) - SUM(m.qty_out) as qty')->get()
            ->map(fn ($r) => ['part' => $r->part_number, 'description' => $r->description, 'group' => $r->part_group, 'uom' => $r->uom, 'qty' => (float) $r->qty, 'rate' => (float) $r->unit_value, 'value' => round((float) $r->qty * (float) $r->unit_value, 2)]);

        return $this->result(['part' => 'Part number', 'description' => 'Description', 'group' => 'Part group', 'uom' => 'UOM', 'qty' => 'Stock', 'rate' => 'Unit value', 'value' => 'Value'], $rows, ['qty', 'value'], ['rate', 'value']);
    }

    private function statement(array $f): array
    {
        $unit = $this->unit();
        $month = ($f['month'] ?? '') !== '' ? Carbon::parse($f['month'])->startOfMonth() : $this->stock->openMonth($unit);
        $saved = DB::table('str_month_stock')->where('unit', $unit)->where('month', $month->toDateString())->get()->keyBy('part_number');
        $rows = $saved->isNotEmpty() ? $saved->values() : $this->monthEnd->statement($unit, $month);
        $parts = $this->part(DB::table('bom_part_numbers as p'), 'p.part_number', $f)->whereIn('p.part_number', $rows->pluck('part_number')->all())->get(['p.part_number', 'pn.description', 'pg.description as part_group'])->keyBy('part_number');
        $rows = $rows->filter(fn ($r) => isset($parts[$r->part_number]) || (($f['group'] ?? '') === '' && ($f['part'] ?? '') === ''))->map(fn ($r) => ['part' => $r->part_number, 'description' => $parts[$r->part_number]->description ?? null, 'group' => $parts[$r->part_number]->part_group ?? null,
            'opening' => (float) $r->opening, 'receipts' => (float) $r->receipts, 'issues' => (float) $r->issues, 'closing' => (float) $r->closing, 'rate' => (float) ($r->unit_value ?? 0), 'value' => (float) ($r->value ?? 0), 'non_moving' => ($r->non_moving ?? false) ? 'Yes' : '']);

        return $this->result(['part' => 'Part number', 'description' => 'Description', 'group' => 'Part group', 'opening' => 'Opening', 'receipts' => 'Receipts', 'issues' => 'Issues', 'closing' => 'Closing', 'rate' => 'WAC', 'value' => 'Value', 'non_moving' => 'Non moving'], $rows, ['opening', 'receipts', 'issues', 'closing', 'value'], ['rate', 'value']);
    }

    private function nonMoving(array $f): array
    {
        $unit = $this->unit();
        $to = Carbon::parse(($f['to'] ?? '') !== '' ? $f['to'] : now()->toDateString());
        $months = max(1, (int) (($f['months'] ?? '') !== '' ? $f['months'] : MonthEndService::NON_MOVING_MONTHS));
        $since = $to->copy()->subMonthsNoOverflow($months)->toDateString();
        $moved = DB::table('str_stock_movements')->where('unit', $unit)->where('type', '!=', 'opening')->where('moved_on', '<=', $to->toDateString())->groupBy('part_number')->selectRaw('part_number, MAX(moved_on) as moved_on')->pluck('moved_on', 'part_number');
        $rows = $this->part(DB::table('str_stock as s'), 's.part_number', $f)->where('s.unit', $unit)->where('s.on_hand', '>', 0)->orderBy('s.part_number')
            ->get(['s.part_number', 'pn.description', 'pn.uom', 'pg.description as part_group', 's.on_hand', 's.unit_value', 's.last_moved_on'])
            ->map(function ($r) use ($moved) {
                $r->last = max((string) ($moved[$r->part_number] ?? ''), (string) $r->last_moved_on);

                return $r;
            })->filter(fn ($r) => $r->last === '' || $r->last < $since)
            ->map(fn ($r) => ['part' => $r->part_number, 'description' => $r->description, 'group' => $r->part_group, 'uom' => $r->uom, 'last' => $this->date($r->last), 'qty' => (float) $r->on_hand, 'rate' => (float) $r->unit_value, 'value' => round((float) $r->on_hand * (float) $r->unit_value, 2)]);

        return $this->result(['part' => 'Part number', 'description' => 'Description', 'group' => 'Part group', 'uom' => 'UOM', 'last' => 'Last moved', 'qty' => 'Stock', 'rate' => 'Unit value', 'value' => 'Value'], $rows, ['qty', 'value'], ['rate', 'value']);
    }

    /** Desktop fillGridExcess, with the same part prefixes left out. */
    private function excess(array $f): array
    {
        $unit = $this->unit();
        $run = DB::table('mrp_runs')->where('unit', $unit)->max('id');
        $need = DB::table('mrp_shortages')->where('run_id', $run)->groupBy('part_number')->selectRaw('part_number, SUM(required) as qty')->pluck('qty', 'part_number');
        $indented = DB::table('mrp_indents')->where('run_id', $run)->where('qty', '>', 0)->pluck('qty', 'part_number');
        $inspection = DB::table('str_grn_lines as l')->join('str_grns as g', 'g.id', '=', 'l.grn_id')->where('g.unit', $unit)->where('g.status', 0)->distinct()->pluck('l.part_number')->flip();
        $skip = '/^(CAPITAL|TOOLING|MAINT|PAINT|PRD|PCK|STELLITE|COLMONOY|INST|CUSSPT)/i';
        $rows = $this->part(DB::table('str_stock as s'), 's.part_number', $f)->where('s.unit', $unit)->where('s.on_hand', '>', 0)->orderBy('s.part_number')
            ->get(['s.part_number', 'pn.description', 'pn.uom', 'pn.safety_stock', 'pg.description as part_group', 's.on_hand', 's.unit_value'])
            ->reject(fn ($r) => preg_match($skip, $r->part_number) === 1 || isset($indented[$r->part_number]) || isset($inspection[$r->part_number]))
            ->map(function ($r) use ($need) {
                $excess = round((float) $r->on_hand - (float) $r->safety_stock - (float) ($need[$r->part_number] ?? 0), 3);

                return ['part' => $r->part_number, 'description' => $r->description, 'group' => $r->part_group, 'uom' => $r->uom, 'qty' => (float) $r->on_hand, 'safety' => (float) $r->safety_stock, 'need' => (float) ($need[$r->part_number] ?? 0), 'excess' => $excess, 'rate' => (float) $r->unit_value, 'value' => round($excess * (float) $r->unit_value, 2)];
            })->filter(fn ($r) => $r['excess'] > 0);

        return $this->result(['part' => 'Part number', 'description' => 'Description', 'group' => 'Part group', 'uom' => 'UOM', 'qty' => 'Stock', 'safety' => 'Safety stock', 'need' => 'MRP requirement', 'excess' => 'Excess', 'rate' => 'Unit value', 'value' => 'Excess value'], $rows, ['excess', 'value'], ['rate', 'value']);
    }

    private function inspection(array $f): array
    {
        $rows = $this->part(DB::table('str_grn_lines as l'), 'l.part_number', $f)->join('str_grns as gr', 'gr.id', '=', 'l.grn_id')->where('gr.unit', $this->unit())->where('gr.status', 0)->orderBy('gr.grn_date')
            ->get(['gr.grn_no', 'gr.grn_date', 'gr.po_no', 'gr.supplier_name', 'l.part_number', 'l.description', 'l.qty_received', 'l.unit_value'])
            ->map(fn ($r) => ['grn' => $r->grn_no, 'date' => $this->date($r->grn_date), 'po' => $r->po_no, 'supplier' => $r->supplier_name, 'part' => $r->part_number, 'description' => $r->description, 'qty' => (float) $r->qty_received, 'days' => (int) Carbon::parse($r->grn_date)->diffInDays(now()), 'value' => round((float) $r->qty_received * (float) $r->unit_value, 2)]);

        return $this->result(['grn' => 'GRN', 'date' => 'Date', 'po' => 'PO', 'supplier' => 'Supplier', 'part' => 'Part number', 'description' => 'Description', 'qty' => 'Received', 'days' => 'Days waiting', 'value' => 'Value'], $rows, ['qty', 'value'], ['value']);
    }

    private function grn(array $f): array
    {
        $q = $this->part(DB::table('str_grn_lines as l'), 'l.part_number', $f)->join('str_grns as gr', 'gr.id', '=', 'l.grn_id')->where('gr.unit', $this->unit())->when(($f['supplier_id'] ?? '') !== '', fn ($w) => $w->where('gr.supplier_id', $f['supplier_id']));
        $statuses = config('fcc_stores.grn_statuses');
        $rows = $this->dates($q, 'gr.grn_date', $f)->orderBy('gr.grn_date')->orderBy('gr.grn_no')->orderBy('l.line_no')
            ->get(['gr.grn_no', 'gr.grn_date', 'gr.po_no', 'gr.supplier_name', 'gr.invoice_no', 'gr.status', 'l.part_number', 'l.description', 'l.batch_no', 'l.qty_received', 'l.qty_accepted', 'l.qty_quarantine_accepted', 'l.qty_conditional', 'l.unit_value'])
            ->map(fn ($r) => ['grn' => $r->grn_no, 'date' => $this->date($r->grn_date), 'po' => $r->po_no, 'supplier' => $r->supplier_name, 'invoice' => $r->invoice_no, 'part' => $r->part_number, 'description' => $r->description, 'batch' => $r->batch_no, 'received' => (float) $r->qty_received, 'accepted' => (float) $r->qty_accepted + (float) $r->qty_quarantine_accepted + (float) $r->qty_conditional, 'rate' => (float) $r->unit_value, 'value' => round((float) $r->qty_received * (float) $r->unit_value, 2), 'status' => $statuses[$r->status] ?? '']);

        return $this->result(['grn' => 'GRN', 'date' => 'Date', 'po' => 'PO', 'supplier' => 'Supplier', 'invoice' => 'Invoice', 'part' => 'Part number', 'description' => 'Description', 'batch' => 'Batch', 'received' => 'Received', 'accepted' => 'Accepted', 'rate' => 'Unit value', 'value' => 'Value', 'status' => 'Status'], $rows, ['received', 'accepted', 'value'], ['rate', 'value']);
    }

    private function issue(array $f): array
    {
        $q = $this->part(DB::table('str_issue_lines as l'), 'l.part_number', $f)->join('str_issues as i', 'i.id', '=', 'l.issue_id')->where('i.unit', $this->unit());
        $rows = $this->dates($q, 'i.issue_date', $f)->orderBy('i.issue_date')->orderBy('i.issue_no')->orderBy('l.sno')
            ->get(['i.issue_no', 'i.issue_date', 'i.iss_no', 'i.serial_no', 'l.part_number', 'pn.description', 'l.qty', 'l.qty_returned', 'l.unit_value'])
            ->map(fn ($r) => ['issue' => $r->issue_no, 'date' => $this->date($r->issue_date), 'order' => $r->iss_no, 'serial' => $r->serial_no, 'part' => $r->part_number, 'description' => $r->description, 'qty' => (float) $r->qty, 'returned' => (float) $r->qty_returned, 'value' => round((float) $r->qty * (float) $r->unit_value, 2)]);

        return $this->result(['issue' => 'Issue slip', 'date' => 'Date', 'order' => 'Assembly order', 'serial' => 'Serial', 'part' => 'Part number', 'description' => 'Description', 'qty' => 'Issued', 'returned' => 'Returned', 'value' => 'Value'], $rows, ['qty', 'returned', 'value'], ['value']);
    }

    private function adjust(array $f): array
    {
        $q = $this->part(DB::table('str_adjustments as a'), 'a.part_number', $f)->where('a.unit', $this->unit());
        $rows = $this->dates($q, 'a.adj_date', $f)->orderBy('a.adj_date')->orderBy('a.adj_no')->get(['a.adj_no', 'a.adj_date', 'a.part_number', 'pn.description', 'a.qty_in', 'a.qty_out', 'a.unit_value', 'a.remarks', 'a.created_by_code'])
            ->map(fn ($r) => ['no' => $r->adj_no, 'date' => $this->date($r->adj_date), 'part' => $r->part_number, 'description' => $r->description, 'in' => (float) $r->qty_in, 'out' => (float) $r->qty_out, 'value' => round(((float) $r->qty_in - (float) $r->qty_out) * (float) $r->unit_value, 2), 'remarks' => $r->remarks, 'by' => $r->created_by_code]);

        return $this->result(['no' => 'Number', 'date' => 'Date', 'part' => 'Part number', 'description' => 'Description', 'in' => 'Added', 'out' => 'Removed', 'value' => 'Value', 'remarks' => 'Reason', 'by' => 'By'], $rows, ['in', 'out', 'value'], ['value']);
    }

    private function partChange(array $f): array
    {
        $q = DB::table('str_part_changes')->where('unit', $this->unit())->when(($f['part'] ?? '') !== '', fn ($w) => $w->where(fn ($x) => $x->where('from_part', 'like', '%'.$f['part'].'%')->orWhere('to_part', 'like', '%'.$f['part'].'%')));
        $rows = $this->dates($q, 'chg_date', $f)->orderBy('chg_date')->orderBy('chg_no')->get()
            ->map(fn ($r) => ['no' => $r->chg_no, 'date' => $this->date($r->chg_date), 'from' => $r->from_part, 'from_qty' => (float) $r->from_qty, 'to' => $r->to_part, 'to_qty' => (float) $r->to_qty, 'state' => $r->approved_on ? 'Implemented '.$this->date($r->approved_on) : 'Pending', 'remarks' => $r->remarks]);

        return $this->result(['no' => 'Number', 'date' => 'Date', 'from' => 'From part', 'from_qty' => 'From qty', 'to' => 'To part', 'to_qty' => 'To qty', 'state' => 'State', 'remarks' => 'Remarks'], $rows, [], []);
    }

    private function dcQuery(array $f): Builder
    {
        $q = DB::table('str_dc_lines as l')->join('str_dcs as d', 'd.id', '=', 'l.dc_id')->where('d.unit', $this->unit())->when(($f['supplier_id'] ?? '') !== '', fn ($w) => $w->where('d.supplier_id', $f['supplier_id']))
            ->when(($f['part'] ?? '') !== '', fn ($w) => $w->where('l.part_number', 'like', '%'.$f['part'].'%'));

        return $this->dates($q, 'd.dc_date', $f)->orderBy('d.dc_date')->orderBy('d.dc_no')->orderBy('l.sno');
    }

    private function dc(array $f): array
    {
        $rows = $this->dcQuery($f)->when(($f['dc_type'] ?? '') !== '', fn ($q) => $q->where('d.dc_type', $f['dc_type']))
            ->get(['d.dc_no', 'd.dc_date', 'd.dc_type', 'd.supplier_name', 'd.po_no', 'l.part_number', 'l.description', 'l.qty', 'l.returned_qty', 'l.grn_qty', 'l.input_per_output', 'l.unit_value'])
            ->map(function ($r) {
                $back = (float) $r->returned_qty + (float) $r->grn_qty * (float) ($r->input_per_output ?: 1);
                $returnable = $r->dc_type !== 'non_returnable';

                return ['dc' => $r->dc_no, 'date' => $this->date($r->dc_date), 'type' => ucwords(str_replace('_', ' ', $r->dc_type)), 'supplier' => $r->supplier_name, 'po' => $r->po_no, 'part' => $r->part_number, 'description' => $r->description, 'qty' => (float) $r->qty, 'back' => round($back, 3), 'pending' => $returnable ? max(0, round((float) $r->qty - $back, 3)) : 0.0, 'value' => round((float) $r->qty * (float) $r->unit_value, 2)];
            })
            ->filter(fn ($r) => match ($f['state'] ?? '') {
                'pending' => $r['pending'] > 0,
                'closed' => $r['pending'] <= 0,
                default => true,
            });

        return $this->result(['dc' => 'DC', 'date' => 'Date', 'type' => 'Type', 'supplier' => 'Supplier', 'po' => 'PO', 'part' => 'Part number', 'description' => 'Description', 'qty' => 'Sent', 'back' => 'Back', 'pending' => 'Pending', 'value' => 'Value'], $rows, ['qty', 'pending', 'value'], ['value']);
    }

    private function absorption(array $f): array
    {
        $returns = DB::table('str_dc_return_lines as r')->join('str_dc_returns as h', 'h.id', '=', 'r.dc_return_id')->groupBy('r.dc_line_id')->selectRaw('r.dc_line_id, GROUP_CONCAT(h.ret_no) as nos')->pluck('nos', 'r.dc_line_id');
        $rows = $this->dcQuery($f)->whereIn('d.dc_type', ['returnable', 'rework', 'subcontract'])->where(fn ($q) => $q->where('l.returned_qty', '>', 0)->orWhere('l.grn_qty', '>', 0))
            ->get(['l.id', 'd.dc_no', 'd.dc_date', 'd.dc_type', 'd.supplier_name', 'd.po_no', 'l.part_number', 'l.output_part', 'l.qty', 'l.returned_qty', 'l.grn_qty', 'l.input_per_output'])
            ->map(fn ($r) => ['dc' => $r->dc_no, 'date' => $this->date($r->dc_date), 'type' => ucfirst($r->dc_type), 'supplier' => $r->supplier_name, 'po' => $r->po_no, 'part' => $r->part_number, 'output' => $r->output_part, 'qty' => (float) $r->qty, 'returned' => (float) $r->returned_qty, 'grn' => round((float) $r->grn_qty * (float) ($r->input_per_output ?: 1), 3), 'balance' => max(0, round((float) $r->qty - (float) $r->returned_qty - (float) $r->grn_qty * (float) ($r->input_per_output ?: 1), 3)), 'returns' => $returns[$r->id] ?? null]);

        return $this->result(['dc' => 'DC', 'date' => 'Date', 'type' => 'Type', 'supplier' => 'Supplier', 'po' => 'PO', 'part' => 'Part sent', 'output' => 'Output part', 'qty' => 'Sent', 'returned' => 'Returned', 'grn' => 'Used by GRN', 'balance' => 'Balance', 'returns' => 'Return notes'], $rows, ['qty', 'returned', 'grn', 'balance'], []);
    }

    /** A closed month reads what was kept; the open month reads the goods as they stand. */
    private function register(string $key, array $f): array
    {
        $unit = $this->unit();
        $open = $this->stock->openMonth($unit)->toDateString();
        $month = ($f['month'] ?? '') !== '' ? Carbon::parse($f['month'])->startOfMonth()->toDateString() : $open;
        $rows = collect($month === $open ? $this->monthEnd->registers($unit) : DB::table('str_month_registers')->where('unit', $unit)->where('month', $month)->get()->map(fn ($r) => (array) $r)->all())->where('register', $key);
        if (($f['part'] ?? '') !== '') {
            $rows = $rows->filter(fn ($r) => stripos($r['part_number'].' '.$r['input_part'], $f['part']) !== false);
        }
        $names = DB::table('bom_part_numbers')->whereIn('part_number', $rows->pluck('part_number')->all())->pluck('description', 'part_number');
        $rows = $rows->map(fn ($r) => ['ref' => $r['ref_no'], 'date' => $this->date($r['ref_date']), 'party' => $r['party'], 'part' => $r['part_number'], 'description' => $names[$r['part_number']] ?? null, 'input' => $r['input_part'], 'qty' => (float) $r['qty'], 'sub' => (float) $r['sub_qty'], 'rate' => (float) $r['unit_value'], 'value' => round((float) $r['qty'] * (float) $r['unit_value'], 2)]);
        $columns = ['ref' => 'Reference', 'date' => 'Date', 'party' => in_array($key, ['wip_assembly', 'wip_shop'], true) ? 'Serial' : 'Supplier', 'part' => 'Part number', 'description' => 'Description'] + ($key === 'wip_sc' ? ['input' => 'Part sent'] : []) + ['qty' => 'Pending'] + ($key === 'wip_shop' ? ['sub' => 'At sub-contractor'] : []) + ['rate' => 'Unit value', 'value' => 'Value'];

        return $this->result($columns, $rows, ['qty', 'value'], ['rate', 'value']);
    }

    private function result(array $columns, Collection $rows, array $sum, array $money): array
    {
        $totals = [];
        foreach ($sum as $col) {
            $totals[$col] = round($rows->sum(fn ($r) => (float) ($r[$col] ?? 0)), 2);
        }

        return ['columns' => $columns, 'rows' => $rows->values(), 'totals' => $totals, 'money' => $money];
    }

    private function date(?string $value): string
    {
        return $value ? Carbon::parse($value)->format('d-m-Y') : '';
    }
}

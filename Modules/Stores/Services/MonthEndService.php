<?php

namespace Modules\Stores\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Month end (desktop StoremonthendStockclosing, Nonmoving, Monthlyvalueclosing). Stock closing proves each balance from the ledger,
 * keeps what the month held, and marks non moving stock. Value closing then sets the weighted average cost of the closed month.
 */
class MonthEndService
{
    /** Desktop: returnable, rework and sub-contract goods may stay out for 180 days. */
    private const DC_DAYS = 180;

    /** Desktop NONMoving_Allreceiptsissues: no receipt or issue for 18 months. */
    public const NON_MOVING_MONTHS = 18;

    public function __construct(private StockService $stock) {}

    /** DCs out too long at the end of the month being closed (desktop chkdcpending). */
    public function overdueDcs(int $unit): Collection
    {
        $cutoff = $this->stock->openMonth($unit)->endOfMonth()->subDays(self::DC_DAYS)->toDateString();

        return $this->pendingDcLines($unit)->filter(fn ($l) => (string) $l->dc_date < $cutoff)
            ->reject(fn ($l) => $l->dc_type !== 'subcontract' && (str_starts_with($l->part_number, 'TOOL') || str_starts_with($l->part_number, 'CAPITAL')))->values();
    }

    private function pendingDcLines(int $unit): Collection
    {
        return DB::table('str_dc_lines as l')->join('str_dcs as d', 'd.id', '=', 'l.dc_id')->where('d.unit', $unit)->whereIn('d.dc_type', ['returnable', 'rework', 'subcontract'])
            ->orderBy('d.dc_date')->get(['d.dc_no', 'd.dc_date', 'd.dc_type', 'd.supplier_name', 'd.po_no', 'l.part_number', 'l.output_part', 'l.qty', 'l.returned_qty', 'l.grn_qty', 'l.input_per_output', 'l.unit_value'])
            ->map(function ($l) {
                $l->pending = round((float) $l->qty - (float) $l->returned_qty - (float) $l->grn_qty * (float) ($l->input_per_output ?: 1), 3);

                return $l;
            })->filter(fn ($l) => $l->pending > 0)->values();
    }

    /** One row per part: what the month took in and gave out. Works for the open month too. */
    public function statement(int $unit, Carbon $month): Collection
    {
        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();
        $before = DB::table('str_stock_movements')->where('unit', $unit)->where('moved_on', '<', $start)->groupBy('part_number')->selectRaw('part_number, SUM(qty_in) - SUM(qty_out) as qty')->pluck('qty', 'part_number');
        $moves = DB::table('str_stock_movements')->where('unit', $unit)->whereBetween('moved_on', [$start, $end])->groupBy('part_number')
            ->selectRaw("part_number, SUM(CASE WHEN type = 'opening' THEN qty_in - qty_out ELSE 0 END) as opening, SUM(CASE WHEN type = 'opening' THEN 0 ELSE qty_in END) as receipts, SUM(CASE WHEN type = 'opening' THEN 0 ELSE qty_out END) as issues")->get()->keyBy('part_number');

        return $before->keys()->merge($moves->keys())->unique()->sort()->values()->map(function ($part) use ($before, $moves) {
            $m = $moves[$part] ?? null;
            $opening = round((float) ($before[$part] ?? 0) + (float) ($m->opening ?? 0), 3);
            $receipts = round((float) ($m->receipts ?? 0), 3);
            $issues = round((float) ($m->issues ?? 0), 3);

            return (object) ['part_number' => $part, 'opening' => $opening, 'receipts' => $receipts, 'issues' => $issues, 'closing' => round($opening + $receipts - $issues, 3)];
        })->reject(fn ($r) => $r->opening == 0.0 && $r->receipts == 0.0 && $r->issues == 0.0)->values();
    }

    /** Balances that the ledger cannot prove. */
    public function unproved(int $unit): Collection
    {
        $held = DB::table('str_stock')->where('unit', $unit)->where('on_hand', '!=', 0)->pluck('on_hand', 'part_number')->map(fn ($q) => (float) $q);
        $ledger = DB::table('str_stock_movements')->where('unit', $unit)->groupBy('part_number')->selectRaw('part_number, SUM(qty_in) - SUM(qty_out) as qty')->pluck('qty', 'part_number')->map(fn ($q) => (float) $q);

        return $held->keys()->merge($ledger->keys())->unique()->filter(fn ($p) => abs(($held[$p] ?? 0) - ($ledger[$p] ?? 0)) > 0.0005)
            ->map(fn ($p) => (object) ['part_number' => $p, 'on_hand' => $held[$p] ?? 0, 'ledger' => $ledger[$p] ?? 0])->values();
    }

    /** Goods not yet in stock or out of it, as they stand now (desktop WIP and quarantine registers). @return list<array<string, mixed>> */
    public function registers(int $unit): array
    {
        $rows = [];
        foreach ($this->pendingDcLines($unit) as $l) {
            $rows[] = ['register' => 'wip_sc', 'ref_no' => $l->dc_no, 'ref_date' => $l->dc_date, 'party' => $l->supplier_name, 'part_number' => $l->output_part ?: $l->part_number, 'input_part' => $l->part_number, 'qty' => $l->pending, 'sub_qty' => 0, 'unit_value' => (float) $l->unit_value];
        }
        $issued = DB::table('str_issue_lines as l')->join('str_issues as i', 'i.id', '=', 'l.issue_id')->join('str_issue_orders as o', 'o.iss_no', '=', 'i.iss_no')->where('i.unit', $unit)->where('o.unit', $unit)
            ->where('o.system_generated', true)->where('o.status', '!=', 2)->whereRaw('o.ord_qty - o.comp_qty > 0')->where('l.part_number', 'not like', 'TOOLING%')->where('l.part_number', 'not like', 'CAPITAL%')
            ->get(['i.iss_no', 'i.issue_date', 'i.serial_no', 'l.part_number', 'l.qty', 'l.qty_returned', 'l.qty_line_rejected', 'l.unit_value']);
        foreach ($issued as $l) {
            $qty = round((float) $l->qty - (float) $l->qty_returned - (float) $l->qty_line_rejected, 3);
            if ($qty > 0) {
                $rows[] = ['register' => 'wip_assembly', 'ref_no' => $l->iss_no, 'ref_date' => $l->issue_date, 'party' => $l->serial_no, 'part_number' => $l->part_number, 'input_part' => null, 'qty' => $qty, 'sub_qty' => 0, 'unit_value' => (float) $l->unit_value];
            }
        }
        $rates = DB::table('str_stock')->where('unit', $unit)->pluck('unit_value', 'part_number');
        $orders = DB::table('ms_shop_orders')->where('unit', $unit)->where('issued', true)->whereNull('cancel_by_code')->whereRaw('qty - acc_qty - rej_qty - can_qty > 0')->get();
        foreach ($orders as $o) {
            $rows[] = ['register' => 'wip_shop', 'ref_no' => $o->order_no, 'ref_date' => $o->order_date, 'party' => $o->serial_no, 'part_number' => $o->part_number, 'input_part' => null, 'qty' => round((float) $o->qty - (float) $o->acc_qty - (float) $o->rej_qty - (float) $o->can_qty, 3),
                'sub_qty' => max(0, round((float) $o->sc_dc_qty - (float) $o->grn_acc_qty - (float) $o->grn_rej_qty - (float) $o->sc_ret_dc_qty, 3)), 'unit_value' => (float) ($rates[$o->part_number] ?? 0)];
        }
        $quarantine = DB::table('str_grn_lines as l')->join('str_grns as g', 'g.id', '=', 'l.grn_id')->where('g.unit', $unit)->where('l.qty_quarantine', '>', 0)->whereIn('g.po_type', config('fcc_stores.subcontract_po_types'))
            ->get(['g.grn_no', 'g.grn_date', 'g.supplier_name', 'l.part_number', 'l.qty_quarantine', 'l.unit_value']);
        foreach ($quarantine as $l) {
            $rows[] = ['register' => 'quarantine', 'ref_no' => $l->grn_no, 'ref_date' => $l->grn_date, 'party' => $l->supplier_name, 'part_number' => $l->part_number, 'input_part' => null, 'qty' => (float) $l->qty_quarantine, 'sub_qty' => 0, 'unit_value' => (float) $l->unit_value];
        }

        return $rows;
    }

    /** Close the open month: refuse while a check fails, keep the month, mark non moving stock, open the next month. @return Carbon the new open month */
    public function closeStock(int $unit, ?string $by): Carbon
    {
        $month = $this->stock->openMonth($unit);
        if ($this->overdueDcs($unit)->isNotEmpty()) {
            throw ValidationException::withMessages(['close' => 'Goods on DC are still out after '.self::DC_DAYS.' days. Kindly clear the DCs listed below.']);
        }
        if (($bad = $this->unproved($unit))->isNotEmpty()) {
            throw ValidationException::withMessages(['close' => "The ledger does not prove the balance of {$bad->count()} parts. Kindly check them before closing."]);
        }

        return DB::transaction(function () use ($unit, $by, $month) {
            $next = $this->stock->closeMonth($unit);
            $key = $month->toDateString();
            $previous = DB::table('str_month_stock')->where('unit', $unit)->where('month', $month->copy()->subMonthNoOverflow()->toDateString())->get()->keyBy('part_number');
            $stock = DB::table('str_stock')->where('unit', $unit)->get(['part_number', 'unit_value', 'non_moving', 'last_moved_on'])->keyBy('part_number');
            $openingRates = DB::table('str_stock_movements')->where('unit', $unit)->where('type', 'opening')->pluck('unit_value', 'part_number');
            $last = DB::table('str_stock_movements')->where('unit', $unit)->where('type', '!=', 'opening')->groupBy('part_number')->selectRaw('part_number, MAX(moved_on) as moved_on')->pluck('moved_on', 'part_number');
            $since = $month->copy()->subMonthsNoOverflow(self::NON_MOVING_MONTHS)->toDateString();

            $rows = $this->statement($unit, $month)->map(function ($r) use ($unit, $key, $previous, $stock, $openingRates, $last, $since) {
                $was = $previous[$r->part_number] ?? null;
                $s = $stock[$r->part_number] ?? null;
                $idle = $r->closing > 0 && $r->receipts == 0.0 && $r->issues == 0.0;
                $moved = max((string) ($last[$r->part_number] ?? ''), (string) ($s->last_moved_on ?? ''));
                $flagged = (bool) ($was->non_moving ?? false);

                return ['unit' => $unit, 'month' => $key, 'part_number' => $r->part_number, 'opening' => $r->opening, 'receipts' => $r->receipts, 'issues' => $r->issues, 'closing' => $r->closing,
                    'opening_rate' => (float) ($was->unit_value ?? $openingRates[$r->part_number] ?? $s->unit_value ?? 0), 'non_moving' => $idle && ($flagged || $moved === '' || $moved < $since)];
            });
            DB::table('str_month_stock')->where('unit', $unit)->where('month', $key)->delete();
            foreach ($rows->chunk(500) as $chunk) {
                DB::table('str_month_stock')->insert($chunk->values()->all());
            }
            DB::table('str_month_registers')->where('unit', $unit)->where('month', $key)->delete();
            foreach (array_chunk($this->registers($unit), 500) as $chunk) {
                DB::table('str_month_registers')->insert(array_map(fn ($r) => $r + ['unit' => $unit, 'month' => $key], $chunk));
            }
            DB::table('str_stock')->where('unit', $unit)->update(['non_moving' => false]);
            $idleParts = $rows->where('non_moving', true)->pluck('part_number');
            foreach ($idleParts->chunk(500) as $chunk) {
                DB::table('str_stock')->where('unit', $unit)->whereIn('part_number', $chunk->all())->update(['non_moving' => true]);
            }
            DB::table('str_month_closings')->updateOrInsert(['unit' => $unit, 'month' => $key], ['stock_closed_at' => now(), 'stock_closed_by_code' => $by, 'parts' => $rows->count(), 'non_moving_parts' => $idleParts->count(), 'updated_at' => now()]);

            return $next;
        });
    }

    /** The month the value closing works on: the last one closed. */
    public function lastClosed(int $unit): ?object
    {
        return DB::table('str_month_closings')->where('unit', $unit)->whereNotNull('stock_closed_at')->orderByDesc('month')->first();
    }

    /** Receipts of a closed month that have no value yet (desktop: applicable unit value not entered). */
    public function unvalued(int $unit, string $month): Collection
    {
        $m = Carbon::parse($month);

        return DB::table('str_stock_movements')->where('unit', $unit)->whereBetween('moved_on', [$m->copy()->startOfMonth()->toDateString(), $m->copy()->endOfMonth()->toDateString()])
            ->whereIn('type', config('fcc_stores.applicable_value_types'))->where('qty_in', '>', 0)->where('unit_value', '<=', 0)->orderBy('moved_on')->get();
    }

    /** Enter the applicable value of a receipt in the month being valued. */
    public function setValue(int $unit, int $movementId, float $value): void
    {
        $closed = $this->lastClosed($unit);
        $row = $closed ? $this->unvalued($unit, $closed->month)->firstWhere('id', $movementId) : null;
        if ($row === null) {
            throw ValidationException::withMessages(['value' => 'This receipt is not waiting for a value.']);
        }
        if ($value <= 0) {
            throw ValidationException::withMessages(['value' => 'Enter a value above zero.']);
        }
        DB::table('str_stock_movements')->where('id', $row->id)->update(['unit_value' => $value, 'updated_at' => now()]);
    }

    /** Qty and value received per part in the month, sub-contract GRNs with the material sent to make them. @return array<string, array{qty: float, value: float}> */
    public function receiptValues(int $unit, Carbon $month): array
    {
        $types = array_merge(config('fcc_stores.applicable_value_types'), ['grn', 'gan_reversal']);
        $moves = DB::table('str_stock_movements')->where('unit', $unit)->whereBetween('moved_on', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])->whereIn('type', $types)->get();
        $grns = DB::table('str_grns')->where('unit', $unit)->whereIn('grn_no', $moves->whereIn('type', ['grn', 'gan_reversal'])->pluck('doc_no')->filter()->unique()->all())->whereIn('po_type', config('fcc_stores.subcontract_po_types'))->pluck('po_no', 'grn_no');
        $out = [];
        foreach ($moves as $m) {
            $rate = (float) $m->unit_value;
            if (isset($grns[$m->doc_no])) {
                $rate += $this->materialPerPiece($grns[$m->doc_no], $m->part_number);
            }
            if ($rate <= 0) {
                continue;
            }
            $qty = (float) $m->qty_in - ($m->type === 'gan_reversal' ? (float) $m->qty_out : 0);
            $out[$m->part_number]['qty'] = ($out[$m->part_number]['qty'] ?? 0) + $qty;
            $out[$m->part_number]['value'] = ($out[$m->part_number]['value'] ?? 0) + $qty * $rate;
        }

        return $out;
    }

    /** Value of what went out on the PO's DCs for one finished piece. */
    private function materialPerPiece(string $poNo, string $part): float
    {
        $base = DB::table('pur_orders')->where('po_no', $poNo)->value('base_no') ?? $poNo;
        $sent = DB::table('str_dc_lines as l')->join('str_dcs as d', 'd.id', '=', 'l.dc_id')->where('d.dc_type', 'subcontract')->where('d.po_no', 'like', "{$base}%")->where('l.output_part', $part)->where('l.qty', '>', 0)
            ->groupBy('l.part_number')->selectRaw('SUM(l.qty * l.unit_value) / SUM(l.qty) as rate, MAX(l.input_per_output) as per')->get();

        return (float) $sent->sum(fn ($s) => (float) $s->rate * (float) ($s->per ?: 1));
    }

    /** Desktop Updatecumwac: (last closing x last rate + receipts) / (last closing + receipt qty). A part with no rate takes its last PO price. */
    public function closeValue(int $unit, ?string $by): object
    {
        $closed = $this->lastClosed($unit);
        if ($closed === null) {
            throw ValidationException::withMessages(['value' => 'Close the stock of a month first.']);
        }
        $month = Carbon::parse($closed->month);
        $earlier = DB::table('str_month_closings')->where('unit', $unit)->where('month', $month->copy()->subMonthNoOverflow()->toDateString())->first();
        if ($earlier !== null && $earlier->value_closed_at === null) {
            throw ValidationException::withMessages(['value' => 'The value of '.Carbon::parse($earlier->month)->format('M Y').' was not closed.']);
        }
        if (($open = $this->unvalued($unit, $closed->month))->isNotEmpty()) {
            throw ValidationException::withMessages(['value' => "{$open->count()} receipts have no value yet. Kindly enter them first."]);
        }

        return DB::transaction(function () use ($unit, $by, $closed, $month) {
            $receipts = $this->receiptValues($unit, $month);
            $rows = DB::table('str_month_stock')->where('unit', $unit)->where('month', $closed->month)->get();
            $rates = [];
            foreach ($rows as $r) {
                $held = (float) $r->opening_rate > 0 ? max(0, (float) $r->opening) : 0;
                $in = $receipts[$r->part_number] ?? ['qty' => 0, 'value' => 0];
                $qty = $held + $in['qty'];
                $rates[$r->part_number] = $qty > 0 ? ($held * (float) $r->opening_rate + $in['value']) / $qty : (float) $r->opening_rate;
            }
            $unpriced = array_keys(array_filter($rates, fn ($rate) => $rate < 0.01));
            $prices = $unpriced === [] ? collect() : DB::table('pur_order_lines as l')->join('pur_orders as o', 'o.id', '=', 'l.order_id')->where('o.unit', $unit)->whereIn('l.part_number', $unpriced)->where('l.unit_value', '>', 0.01)
                ->orderBy('o.po_date')->pluck('l.unit_value', 'l.part_number');
            // A receipt after the month end has already moved the running rate, so only quiet parts take the closed rate
            $later = DB::table('str_stock_movements')->where('unit', $unit)->where('moved_on', '>', $month->copy()->endOfMonth()->toDateString())->where('qty_in', '>', 0)->distinct()->pluck('part_number')->flip();
            $total = 0.0;
            foreach ($rows as $r) {
                $rate = round($rates[$r->part_number] < 0.01 ? (float) ($prices[$r->part_number] ?? 0) : $rates[$r->part_number], 4);
                $value = round((float) $r->closing * $rate, 2);
                $total += $value;
                DB::table('str_month_stock')->where('id', $r->id)->update(['unit_value' => $rate, 'value' => $value]);
                if ($rate > 0 && ! isset($later[$r->part_number])) {
                    DB::table('str_stock')->where('unit', $unit)->where('part_number', $r->part_number)->update(['unit_value' => $rate]);
                }
            }
            DB::table('str_month_closings')->where('id', $closed->id)->update(['value_closed_at' => now(), 'value_closed_by_code' => $by, 'closing_value' => round($total, 2), 'updated_at' => now()]);

            return DB::table('str_month_closings')->where('id', $closed->id)->first();
        });
    }
}

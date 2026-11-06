<?php

namespace Modules\Quality\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\MachineShop\Services\ShopOrderService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\PurchaseOrderLine;
use Modules\Purchase\Services\PurchaseOrderService;
use Modules\Stores\Models\Grn;
use Modules\Stores\Services\GrnService;
use Modules\Stores\Services\StockService;

/**
 * Goods Acceptance Note (desktop Quality GRNDetails): Quality splits each received quantity. Accepted goods enter stock;
 * what is refused goes back to the PO balance so the supplier still owes it. Saving again applies only the difference.
 */
class InspectionService
{
    public const QTY_FIELDS = ['qty_accepted', 'qty_quarantine', 'qty_quarantine_accepted', 'qty_conditional', 'qty_rework', 'qty_rejected', 'qty_scrap', 'qty_nrdc'];

    public function __construct(private StockService $stock, private PurchaseOrderService $orders) {}

    /**
     * @param  array{qa_date: string, qa_remarks?: ?string, quarantine_remarks?: ?string, qc_delay_reason_id?: mixed}  $h
     * @param  array<int, array<string, mixed>>  $quantities  keyed by line number
     * @param  list<array{line_no: int, option_id: mixed, qty: mixed, batch_no?: ?string, issues?: list<string>}>  $entries  QC status
     */
    public function save(Grn $grn, array $h, array $quantities, array $entries, User $by): Grn
    {
        $date = Carbon::parse($h['qa_date'])->startOfDay();
        $this->check($grn, $date, $quantities, $entries);
        $code = $by->empcode ?: $by->username;

        return DB::transaction(function () use ($grn, $h, $quantities, $entries, $date, $code) {
            $stocked = in_array($grn->po_type, config('fcc_stores.stocked_po_types'), true);
            $imported = in_array($grn->po_type, config('fcc_stores.import_po_types'), true);
            $order = $this->currentOrder($grn);
            $factor = $this->rateToInr($order);
            $shop = $order?->shop_order_no ? DB::table('ms_shop_orders')->where('order_no', $order->shop_order_no)->first() : null;
            $stocked = $stocked && $shop === null; // it reaches stock later through the SRN

            foreach ($grn->lines as $line) {
                $new = array_map(fn ($f) => round((float) ($quantities[$line->line_no][$f] ?? 0), 3), array_combine(self::QTY_FIELDS, self::QTY_FIELDS));
                $before = $line->stockedQty();
                $rejectedBefore = (float) $line->qty_rejected;
                $backBefore = $this->backToPo($grn, $line->toArray());
                $line->forceFill($new)->save();
                $delta = round($line->stockedQty() - $before, 3);

                if ($stocked && $delta != 0.0) {
                    $options = ['doc_no' => $grn->grn_no, 'line' => $line->line_no, 'by' => $code, 'import' => $imported];
                    $delta > 0
                        ? $this->stock->post($grn->unit, $line->part_number, 'grn', $delta, 0, $date, $options + ['unit_value' => (float) $line->unit_value * $factor])
                        : $this->stock->post($grn->unit, $line->part_number, 'gan_reversal', 0, -$delta, $date, $options);
                }
                if ($shop !== null) {
                    DB::table('ms_shop_orders')->where('id', $shop->id)->update(['grn_acc_qty' => DB::raw('grn_acc_qty + '.$delta), 'grn_rej_qty' => DB::raw('grn_rej_qty + '.round((float) $line->qty_rejected - $rejectedBefore, 3))]);
                }
                $back = round($this->backToPo($grn, $line->toArray()) - $backBefore, 3);
                if ($back != 0.0 && $order !== null) {
                    $po = PurchaseOrderLine::where('order_id', $order->id)->where('line_no', $line->line_no)->where('part_number', $line->part_number)->lockForUpdate()->first();
                    $po?->forceFill(['received_qty' => max(0, round((float) $po->received_qty - $back, 3))])->save();
                }
                DB::table('qc_inspections')->insert(['grn_id' => $grn->id, 'line_no' => $line->line_no, 'inspected_on' => $date->toDateString(), 'inspected_by_code' => $code,
                    'created_at' => now(), 'updated_at' => now()] + $new);
            }

            if ($shop !== null) {
                app(ShopOrderService::class)->recalculate($shop->id);
            }

            DB::table('qc_status_entries')->where('grn_id', $grn->id)->delete();
            foreach (array_values($entries) as $n => $e) {
                DB::table('qc_status_entries')->insert(['grn_id' => $grn->id, 'line_no' => (int) $e['line_no'], 'sno' => $n + 1, 'batch_no' => ($e['batch_no'] ?? '') ?: null,
                    'option_id' => (int) $e['option_id'], 'qty' => (float) $e['qty'], 'issues' => json_encode(array_values($e['issues'] ?? [])), 'created_at' => now(), 'updated_at' => now()]);
            }

            $quarantine = $grn->lines()->sum('qty_quarantine') > 0;
            $csp = in_array($grn->po_type, [9, 10], true);
            $grn->forceFill(['status' => $csp && ! $quarantine ? 2 : ($grn->status === 3 ? 3 : Grn::QA_DONE), 'qa_date' => $date, 'qa_by_code' => $code,
                'qa_remarks' => ($h['qa_remarks'] ?? '') ?: null, 'quarantine_remarks' => ($h['quarantine_remarks'] ?? '') ?: null,
                'qc_delay_reason_id' => ($h['qc_delay_reason_id'] ?? '') ?: null])->save();
            if ($order !== null) {
                GrnService::syncOrderStatus($order);
            }

            return $grn->fresh('lines');
        });
    }

    /**
     * Quantity the supplier still owes because of this line. Sub-contract: only rework; others: all that is not
     * accepted or held in quarantine (desktop AddPartNumBALQTYDetailsToPO).
     */
    private function backToPo(Grn $grn, array $l): float
    {
        if ($grn->status === Grn::AWAITING_QA && (float) $l['qty_accepted'] + (float) $l['qty_quarantine'] + (float) $l['qty_quarantine_accepted'] + (float) $l['qty_conditional']
            + (float) $l['qty_rework'] + (float) $l['qty_rejected'] + (float) $l['qty_scrap'] + (float) $l['qty_nrdc'] == 0.0) {
            return 0.0; // not inspected yet
        }
        if (in_array($grn->po_type, config('fcc_stores.subcontract_po_types'), true)) {
            return (float) $l['qty_rework'];
        }

        return (float) $l['qty_received'] - (float) $l['qty_accepted'] - (float) $l['qty_quarantine_accepted'] - (float) $l['qty_conditional'] - (float) $l['qty_quarantine'];
    }

    /** The PO the balance lives on now: the GRN's PO, or its latest amendment. */
    private function currentOrder(Grn $grn): ?PurchaseOrder
    {
        $order = $grn->order;

        return $order === null ? null : PurchaseOrder::where('base_no', $order->base_no)->orderByDesc('amendment_no')->first();
    }

    /** Stock is valued in rupees. */
    private function rateToInr(?PurchaseOrder $order): float
    {
        return $order !== null && (float) $order->total_value > 0 ? $this->orders->valueInInr($order) / (float) $order->total_value : 1.0;
    }

    private function check(Grn $grn, Carbon $date, array $quantities, array $entries): void
    {
        if ($grn->status === 2 && ! in_array($grn->po_type, [9, 10], true)) {
            throw ValidationException::withMessages(['grn' => 'Bill passed: this GRN cannot change.']);
        }
        if ($grn->qa_date !== null && $grn->qa_date->lt($this->stock->openMonth($grn->unit))) {
            throw ValidationException::withMessages(['grn' => 'Cannot modify GRN because stock already closed.']);
        }
        if ($date->lt($grn->grn_date)) {
            throw ValidationException::withMessages(['qa_date' => 'QA date should be greater than GRN date.']);
        }
        $this->stock->assertDateOpen($grn->unit, $date, 'qa_date');

        $byOption = [];
        foreach ($entries as $e) {
            $key = (int) $e['line_no'].'|'.(int) $e['option_id'];
            $byOption[$key] = ($byOption[$key] ?? 0) + (float) $e['qty'];
        }
        $misc = in_array($grn->po_type, config('fcc_stores.misc_po_types'), true);
        foreach ($grn->lines as $line) {
            $q = $quantities[$line->line_no] ?? [];
            $sum = array_sum(array_map(fn ($f) => (float) ($q[$f] ?? 0), self::QTY_FIELDS));
            if (abs($sum - (float) $line->qty_received) > 0.0005) {
                throw ValidationException::withMessages(["lines.{$line->line_no}" => "Invalid quantity for part number {$line->part_number}: the split must add up to the received quantity."]);
            }
            if ($misc) {
                continue;
            }
            foreach (config('fcc_quality.option_quantity') as $option => $field) {
                if (abs(($byOption[$line->line_no.'|'.$option] ?? 0) - (float) ($q[$field] ?? 0)) > 0.0005) {
                    throw ValidationException::withMessages(["lines.{$line->line_no}" => "Quality status not updated for S.no {$line->line_no}: it must match the quantities entered."]);
                }
            }
        }
    }
}

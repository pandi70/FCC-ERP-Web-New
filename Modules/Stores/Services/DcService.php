<?php

namespace Modules\Stores\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\MachineShop\Services\ShopOrderService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\SubcontractService;

/**
 * Delivery challans (desktop Delivery Challan, DC Reconciliation).
 * Returnable and sub-contract DCs take stock out and returns bring it back. Rework and non-returnable DCs carry goods
 * refused at the GRN, which never entered stock. Manual DCs are free text.
 */
class DcService
{
    public const TYPES = ['returnable' => 'Returnable DC', 'subcontract' => 'Sub-contract DC', 'rework' => 'Rework DC', 'non_returnable' => 'Non-returnable DC', 'manual' => 'Manual DC'];

    public function __construct(private StockService $stock, private IssueService $issues) {}

    private function number(string $type, int $unit, bool $notOwnGrn): string
    {
        if ($type === 'non_returnable' && $notOwnGrn) { // against a line rejection, or sent to someone other than the GRN supplier
            return $this->issues->number('dc-nl', 'FCC_DNL', 4, 'str_dcs', 'dc_no', $unit);
        }

        return match ($type) {
            'subcontract' => $this->issues->number('dc-sc', 'DC', 4, 'str_dcs', 'dc_no', $unit),
            'non_returnable' => $this->issues->number('dc-nr', 'FCC_DCN', 4, 'str_dcs', 'dc_no', $unit),
            'manual' => $this->issues->number('dc-man', 'DCM', 4, 'str_dcs', 'dc_no', $unit),
            default => $this->issues->number('dc-ret', 'FCC-DC', 4, 'str_dcs', 'dc_no', $unit),
        };
    }

    /**
     * @param  array<string, mixed>  $h  dc_date, supplier_id, transporter_id, lr_no, remarks, cgst, sgst, igst, order_id (sub-contract), grn_id (rework, non-returnable)
     * @param  list<array<string, mixed>>  $lines  part_number, qty, unit_value, batch_no; sub-contract: po_line_no, input_per_output; GRN based: grn_line_id; manual: description
     */
    public function raise(string $type, int $unit, array $h, array $lines, User $by): object
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $date = Carbon::parse($h['dc_date'])->startOfDay();
        $this->stock->assertDateOpen($unit, $date, 'dc_date');
        $supplier = Supplier::find($h['supplier_id'] ?? 0) ?? throw ValidationException::withMessages(['supplier_id' => 'Invalid supplier.']);
        if (($block = $supplier->orderBlock()) !== null) {
            throw ValidationException::withMessages(['supplier_id' => $block]);
        }
        $lines = array_values(array_filter($lines, fn ($l) => (float) ($l['qty'] ?? 0) > 0));
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Kindly enter the quantity.']);
        }
        $order = null;
        if ($type === 'subcontract') {
            $order = PurchaseOrder::find($h['order_id'] ?? 0);
            if ($order === null || (int) $order->unit !== $unit || $order->status !== 'open' || ! in_array($order->po_type, config('fcc_stores.subcontract_po_types'), true) || $order->supplier_id !== $supplier->id) {
                throw ValidationException::withMessages(['order_id' => 'Select an open sub-contract PO of this supplier.']);
            }
            if ($order->po_date->gt($date)) {
                throw ValidationException::withMessages(['dc_date' => 'Order date is later than the DC date. Kindly check.']);
            }
        }
        $lr = null;
        if (in_array($type, ['returnable', 'non_returnable'], true) && ($h['line_rejection_id'] ?? '') !== '' && ($h['line_rejection_id'] ?? null) !== null) {
            $lr = DB::table('str_line_rejections')->where('id', $h['line_rejection_id'])->where('unit', $unit)->first() ?? throw ValidationException::withMessages(['line_rejection_id' => 'Select the line rejection.']);
        }
        $grn = in_array($type, ['rework', 'non_returnable'], true) && $lr === null ? DB::table('str_grns')->find($h['grn_id'] ?? 0) : null;
        if (($type === 'rework' || ($type === 'non_returnable' && $lr === null)) && ($grn === null || (int) $grn->unit !== $unit)) {
            throw ValidationException::withMessages(['grn_id' => 'Select the GRN.']);
        }
        if ($type === 'non_returnable' && trim((string) ($h['debit_note_no'] ?? '')) === '') {
            throw ValidationException::withMessages(['debit_note_no' => 'Debit note number should not be blank.']);
        }
        $code = $by->empcode ?: $by->username;

        return DB::transaction(function () use ($type, $unit, $h, $lines, $date, $supplier, $order, $grn, $lr, $code) {
            $no = $this->number($type, $unit, $lr !== null || ($grn !== null && (int) $grn->supplier_id !== $supplier->id));
            $id = DB::table('str_dcs')->insertGetId(['unit' => $unit, 'dc_no' => $no, 'dc_type' => $type, 'dc_date' => $date->toDateString(), 'supplier_id' => $supplier->id, 'supplier_name' => $supplier->name, 'order_id' => $order?->id,
                'po_no' => $order?->po_no ?? $grn?->po_no, 'grn_no' => $grn?->grn_no, 'line_rejection_id' => $lr?->id, 'line_rejection_no' => $lr?->lr_no, 'debit_note_no' => trim((string) ($h['debit_note_no'] ?? '')) ?: null, 'debit_note_date' => ($h['debit_note_date'] ?? '') ?: null, 'transporter_id' => ($h['transporter_id'] ?? '') ?: null, 'lr_no' => ($h['lr_no'] ?? '') ?: null, 'remarks' => ($h['remarks'] ?? '') ?: null,
                'cgst' => (float) ($h['cgst'] ?? 0), 'sgst' => (float) ($h['sgst'] ?? 0), 'igst' => (float) ($h['igst'] ?? 0), 'created_by_code' => $code, 'created_at' => now(), 'updated_at' => now()]);
            $taxable = 0.0;
            foreach ($lines as $n => $l) {
                $row = $lr !== null ? $this->rejectedLine($type, $lr, $l) : $this->line($type, $unit, $l, $order, $grn, $date, $no, $n + 1, $code);
                DB::table('str_dc_lines')->insert($row + ['dc_id' => $id, 'sno' => $n + 1]);
                $taxable += (float) $row['qty'] * (float) $row['unit_value'];
            }
            if ($type === 'non_returnable' && $taxable <= 0) {
                throw ValidationException::withMessages(['lines' => 'Total value is less than or equal to zero.']);
            }
            DB::table('str_dcs')->where('id', $id)->update(['taxable_value' => round($taxable, 2)]);

            return DB::table('str_dcs')->find($id);
        });
    }

    /** Rejected goods left stock with the line rejection, so the DC only records that they went (desktop linerej update). */
    private function rejectedLine(string $type, object $lr, array $l): array
    {
        [$decided, $entered] = $type === 'returnable' ? ['qty_dc_return', 'dc_return_entered'] : ['qty_nrdc', 'nrdc_entered'];
        $qty = round((float) $l['qty'], 3);
        $row = DB::table('str_line_rejections')->where('id', $lr->id)->lockForUpdate()->first();
        $free = (float) $row->{$decided} - (float) $row->{$entered};
        if ($qty > $free + 0.0005) {
            throw ValidationException::withMessages(['lines' => "Only {$free} of {$lr->part_number} is available for this DC."]);
        }
        DB::table('str_line_rejections')->where('id', $lr->id)->update([$entered => round((float) $row->{$entered} + $qty, 3), 'updated_at' => now()]);
        $value = (float) ($l['unit_value'] ?? 0);

        return ['part_number' => $lr->part_number, 'description' => null, 'batch_no' => ($l['batch_no'] ?? '') ?: $lr->batch_no, 'qty' => $qty, 'unit_value' => $value > 0 ? $value : (float) $lr->unit_value];
    }

    /** @return array<string, mixed> */
    private function line(string $type, int $unit, array $l, ?PurchaseOrder $order, ?object $grn, Carbon $date, string $no, int $sno, string $code): array
    {
        $qty = round((float) $l['qty'], 3);
        $part = trim((string) ($l['part_number'] ?? ''));
        $row = ['part_number' => $part, 'description' => ($l['description'] ?? '') ?: null, 'batch_no' => ($l['batch_no'] ?? '') ?: null, 'qty' => $qty, 'unit_value' => (float) ($l['unit_value'] ?? 0)];

        if ($type === 'manual') {
            if (trim((string) $row['description']) === '') {
                throw ValidationException::withMessages(['lines' => 'Kindly enter the description.']);
            }

            return $row;
        }
        if (in_array($type, ['rework', 'non_returnable'], true)) {
            $grnLine = DB::table('str_grn_lines')->where('id', $l['grn_line_id'] ?? 0)->where('grn_id', $grn->id)->lockForUpdate()->first() ?? throw ValidationException::withMessages(['lines' => 'Select the GRN line.']);
            $column = $type === 'rework' ? 'rework_dc_qty' : 'nrdc_dc_qty';
            $free = $type === 'rework' ? (float) $grnLine->qty_rework - (float) $grnLine->rework_dc_qty : (float) $grnLine->qty_rejected + (float) $grnLine->qty_nrdc - (float) $grnLine->nrdc_dc_qty;
            if ($qty > $free + 0.0005) {
                throw ValidationException::withMessages(['lines' => "Only {$free} of {$grnLine->part_number} is available for this DC."]);
            }
            DB::table('str_grn_lines')->where('id', $grnLine->id)->update([$column => round((float) $grnLine->{$column} + $qty, 3)]);

            return ['part_number' => $grnLine->part_number, 'unit_value' => $grnLine->unit_value, 'po_line_no' => $grnLine->line_no] + $row;
        }

        if (! DB::table('bom_part_numbers')->where('part_number', $part)->exists()) {
            throw ValidationException::withMessages(['lines' => "{$part} is not in the part number master."]);
        }
        if ($row['unit_value'] <= 0) {
            $row['unit_value'] = (float) DB::table('str_stock')->where('unit', $unit)->where('part_number', $part)->value('unit_value');
        }
        $shop = $type === 'subcontract' && $order->shop_order_no ? DB::table('ms_shop_orders')->where('order_no', $order->shop_order_no)->lockForUpdate()->first() : null;
        if ($shop === null) { // shop order goods are work in progress, not stock
            $this->stock->post($unit, $part, 'dc_out', 0, $qty, $date, ['doc_no' => $no, 'line' => $sno, 'by' => $code]);
        }
        if ($type === 'returnable') {
            return $row;
        }

        $poLine = $order->lines()->where('line_no', (int) ($l['po_line_no'] ?? 0))->first() ?? throw ValidationException::withMessages(['lines' => 'Select the PO line.']);
        $ratio = (float) ($l['input_per_output'] ?? 1) ?: 1.0;
        $sent = (float) DB::table('str_dc_lines as d')->join('str_dcs as c', 'c.id', '=', 'd.dc_id')->where('c.dc_type', 'subcontract')->where('c.po_no', 'like', "{$order->base_no}%")->where('d.po_line_no', $poLine->line_no)->where('d.part_number', $part)
            ->selectRaw('COALESCE(SUM(d.qty - d.returned_qty), 0) as q')->value('q');
        if (($sent + $qty) / $ratio > (float) $poLine->qty + 0.0005) {
            throw ValidationException::withMessages(['lines' => "Quantity mismatch in PO line {$poLine->line_no}: more than the PO needs has been sent."]);
        }

        if ($shop !== null) {
            $free = app(ShopOrderService::class)->pendingAt($shop, (int) $shop->sc_from_seq);
            if ($qty > $free + 0.0005) {
                throw ValidationException::withMessages(['lines' => "Only {$free} is ready at the shop for this step."]);
            }
            DB::table('ms_shop_orders')->where('id', $shop->id)->update(['sc_dc_qty' => round((float) $shop->sc_dc_qty + $qty, 3), 'updated_at' => now()]);
        }
        app(SubcontractService::class)->moved($order->base_no, $poLine->part_number, $part, $qty);

        return $row + ['po_line_no' => $poLine->line_no, 'output_part' => $poLine->part_number, 'input_per_output' => $ratio];
    }

    /** Sub-contract output a GRN can still accept against DCs of this PO line. */
    public function receivable(string $baseNo, int $lineNo): float
    {
        return (float) $this->openLines($baseNo, $lineNo)->sum(fn ($l) => ((float) $l->qty - (float) $l->returned_qty) / (float) $l->input_per_output - (float) $l->grn_qty);
    }

    private function openLines(string $baseNo, int $lineNo)
    {
        return DB::table('str_dc_lines as d')->join('str_dcs as c', 'c.id', '=', 'd.dc_id')->where('c.dc_type', 'subcontract')->where('c.po_no', 'like', "{$baseNo}%")->where('d.po_line_no', $lineNo)->orderBy('c.dc_date')->orderBy('d.id')
            ->get(['d.id', 'd.qty', 'd.returned_qty', 'd.input_per_output', 'd.grn_qty']);
    }

    /** Book a sub-contract GRN against its DCs, oldest first (desktop AddGrnQtytoDCDetails). */
    public function bookGrn(string $baseNo, int $lineNo, float $qty): void
    {
        foreach ($this->openLines($baseNo, $lineNo) as $l) {
            $free = ((float) $l->qty - (float) $l->returned_qty) / (float) $l->input_per_output - (float) $l->grn_qty;
            $take = min($free, $qty);
            if ($take > 0) {
                DB::table('str_dc_lines')->where('id', $l->id)->update(['grn_qty' => round((float) $l->grn_qty + $take, 3)]);
                $qty -= $take;
            }
        }
    }

    /**
     * DC Reconciliation: what comes back from the supplier.
     *
     * @param  array<string, mixed>  $h  ret_date, supplier_dc_no, supplier_dc_date, reason, transporter_id, lr_no
     * @param  array<int|string, mixed>  $quantities  dc line id => quantity
     */
    public function receiveBack(int $dcId, array $h, array $quantities, User $by): object
    {
        $dc = DB::table('str_dcs')->find($dcId) ?? abort(404);
        if ($dc->dc_type === 'non_returnable') {
            throw ValidationException::withMessages(['dc' => 'A non-returnable DC does not come back.']);
        }
        $date = Carbon::parse($h['ret_date'])->startOfDay();
        $this->stock->assertDateOpen($dc->unit, $date, 'ret_date');
        if ($date->lt(Carbon::parse($dc->dc_date))) {
            throw ValidationException::withMessages(['ret_date' => 'Date should be greater than the DC raised date.']);
        }
        if (trim((string) ($h['supplier_dc_no'] ?? '')) === '') {
            throw ValidationException::withMessages(['supplier_dc_no' => 'Invalid supplier DC number.']);
        }
        if (DB::table('str_dc_returns')->where('dc_id', $dc->id)->where('supplier_dc_no', trim($h['supplier_dc_no']))->exists()) {
            throw ValidationException::withMessages(['supplier_dc_no' => 'Supplier DC number already updated.']);
        }
        if ($dc->dc_type === 'subcontract' && trim((string) ($h['reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['reason' => 'Reason should not be empty.']);
        }
        $wanted = array_filter(array_map('floatval', $quantities), fn ($q) => $q > 0);
        if ($wanted === []) {
            throw ValidationException::withMessages(['lines' => 'Invalid received quantity.']);
        }
        $code = $by->empcode ?: $by->username;

        return DB::transaction(function () use ($dc, $h, $wanted, $date, $code) {
            $no = $dc->dc_type === 'subcontract' ? $this->issues->number('dc-ret-sc', 'Ret_DC', 4, 'str_dc_returns', 'ret_no', $dc->unit) : $this->issues->number('dc-ret-m', 'MDC_RET', 4, 'str_dc_returns', 'ret_no', $dc->unit);
            $id = DB::table('str_dc_returns')->insertGetId(['unit' => $dc->unit, 'ret_no' => $no, 'dc_id' => $dc->id, 'ret_date' => $date->toDateString(), 'supplier_dc_no' => trim($h['supplier_dc_no']), 'supplier_dc_date' => ($h['supplier_dc_date'] ?? '') ?: null,
                'reason' => ($h['reason'] ?? '') ?: null, 'transporter_id' => ($h['transporter_id'] ?? '') ?: null, 'lr_no' => ($h['lr_no'] ?? '') ?: null, 'needs_qa' => $dc->dc_type === 'returnable', 'created_by_code' => $code, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($wanted as $lineId => $qty) {
                $line = DB::table('str_dc_lines')->where('id', $lineId)->where('dc_id', $dc->id)->lockForUpdate()->first() ?? throw ValidationException::withMessages(['lines' => 'DC changed. Kindly reopen it.']);
                $used = (float) $line->grn_qty * (float) $line->input_per_output;
                if ($qty > (float) $line->qty - (float) $line->returned_qty - $used + 0.0005) {
                    throw ValidationException::withMessages(["lines.{$lineId}" => 'Invalid received quantity in delivery challan.']);
                }
                DB::table('str_dc_return_lines')->insert(['dc_return_id' => $id, 'dc_line_id' => $line->id, 'qty' => $qty]);
                DB::table('str_dc_lines')->where('id', $line->id)->update(['returned_qty' => round((float) $line->returned_qty + $qty, 3)]);
                if ($dc->dc_type === 'subcontract') { // returnable goods wait for Quality
                    $order = DB::table('pur_orders')->find($dc->order_id);
                    if ($order?->shop_order_no) { // back to the shop, not to stock
                        DB::table('ms_shop_orders')->where('order_no', $order->shop_order_no)->increment('sc_ret_dc_qty', $qty);
                    } else {
                        $this->stock->post($dc->unit, $line->part_number, 'dc_in', $qty, 0, $date, ['doc_no' => $no, 'by' => $code, 'unit_value' => $line->unit_value]);
                    }
                    if ($order !== null) {
                        app(SubcontractService::class)->moved($order->base_no, (string) $line->output_part, $line->part_number, 0, $qty);
                    }
                }
            }

            return DB::table('str_dc_returns')->find($id);
        });
    }

    /**
     * DC Return QA: what Quality accepts enters stock, scrap and NRDC go to their counts.
     *
     * @param  array<int|string, array<string, mixed>>  $lines  return line id => acc, scrap, nrdc
     */
    public function qaReturn(int $returnId, string $date, ?string $remarks, array $lines, User $by): void
    {
        $ret = DB::table('str_dc_returns')->find($returnId) ?? abort(404);
        if ($ret->qa_on !== null || ! $ret->needs_qa) {
            throw ValidationException::withMessages(['qa' => 'QA is already done for this return.']);
        }
        $on = Carbon::parse($date)->startOfDay();
        $this->stock->assertDateOpen($ret->unit, $on, 'qa_on');
        if ($on->lt(Carbon::parse($ret->ret_date))) {
            throw ValidationException::withMessages(['qa_on' => 'QA date should not be before the return date.']);
        }
        $code = $by->empcode ?: $by->username;
        DB::transaction(function () use ($ret, $on, $remarks, $lines, $code) {
            foreach (DB::table('str_dc_return_lines as r')->join('str_dc_lines as l', 'l.id', '=', 'r.dc_line_id')->where('r.dc_return_id', $ret->id)->get(['r.id', 'r.qty', 'l.part_number', 'l.unit_value']) as $line) {
                [$acc, $scrap, $nrdc] = [(float) ($lines[$line->id]['acc'] ?? 0), (float) ($lines[$line->id]['scrap'] ?? 0), (float) ($lines[$line->id]['nrdc'] ?? 0)];
                if (abs($acc + $scrap + $nrdc - (float) $line->qty) > 0.0005) {
                    throw ValidationException::withMessages(['qa' => "Invalid quantity for the part number {$line->part_number}."]);
                }
                DB::table('str_dc_return_lines')->where('id', $line->id)->update(['acc_qty' => $acc, 'scrap_qty' => $scrap, 'nrdc_qty' => $nrdc]);
                if ($acc > 0) {
                    $this->stock->post($ret->unit, $line->part_number, 'dc_in', $acc, 0, $on, ['doc_no' => $ret->ret_no, 'by' => $code, 'unit_value' => $line->unit_value]);
                }
                if ($scrap + $nrdc > 0) {
                    DB::table('str_stock')->insertOrIgnore(['unit' => $ret->unit, 'part_number' => $line->part_number]);
                    DB::table('str_stock')->where('unit', $ret->unit)->where('part_number', $line->part_number)->update(['scrap' => DB::raw('scrap + '.$scrap), 'nrdc' => DB::raw('nrdc + '.$nrdc)]);
                }
            }
            DB::table('str_dc_returns')->where('id', $ret->id)->update(['qa_on' => $on->toDateString(), 'qa_by_code' => $code, 'qa_remarks' => trim((string) $remarks) ?: null, 'updated_at' => now()]);
        });
    }

    public function setEwayBill(int $dcId, string $no): void
    {
        DB::table('str_dcs')->where('id', $dcId)->update(['eway_bill_no' => trim($no) ?: null, 'updated_at' => now()]);
    }
}

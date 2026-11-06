<?php

namespace Modules\Stores\Services;

use App\Models\User;
use App\Support\NumberingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Stores\Models\Grn;

/** Goods Receipt Note (desktop Stores GRNDetails): goods arrive against a PO and wait for Quality. */
class GrnService
{
    public function __construct(private NumberingService $numbers, private StockService $stock, private DcService $dcs) {}

    /** Open approved POs with something left to receive. */
    public function receivableOrders(int $unit)
    {
        return PurchaseOrder::query()->where('unit', $unit)->where('status', 'open')->whereIn('approval_status', [PurchaseOrder::APPROVED, PurchaseOrder::SENT])
            ->whereHas('lines', fn ($q) => $q->whereColumn('received_qty', '<', 'qty'))->with('supplier:id,code,name')->orderByDesc('po_date');
    }

    /** Financial year of a date, two digits: Mar 2027 is 26, Apr 2027 is 27. */
    public static function financialYear(Carbon $date): int
    {
        return (int) $date->copy()->subMonths(3)->format('y');
    }

    /** GRN + financial year + 5 digits, e.g. GRN2600003. */
    public function nextNumber(Carbon $date, int $unit): string
    {
        $yy = str_pad((string) self::financialYear($date), 2, '0', STR_PAD_LEFT);
        $used = DB::table('str_grns')->where('grn_no', 'like', "GRN{$yy}%")->pluck('grn_no')->map(fn ($n) => (int) substr($n, 5))->max() ?? 0;
        $this->numbers->ensure("grn.{$yy}", $unit, $used + 1, 5, "GRN{$yy}");

        return $this->numbers->next("grn.{$yy}", $unit);
    }

    /**
     * Desktop CastinNumber: year letter + GRN running number + line letter + quantity, e.g. Z00003A2.
     * The old code stopped at year 26 (Z); from then on the letters run on as AA, AB ...
     */
    public static function castingNumber(int $year, string $running, int $line, int $qty): string
    {
        return self::letters($year).$running.self::letters($line).$qty;
    }

    private static function letters(int $n): string
    {
        $out = '';
        while ($n > 0) {
            $n--;
            $out = chr(65 + $n % 26).$out;
            $n = intdiv($n, 26);
        }

        return $out;
    }

    /**
     * @param  array{grn_date: string, invoice_no: string, invoice_date: string, gate_no: string, gate_date: string, transporter_id?: mixed, lr_no?: ?string, stores_remarks?: ?string}  $h
     * @param  array<int, array{line_no: int, qty: mixed, batch_no?: ?string, weight?: mixed, hs_code?: ?string}>  $lines
     */
    public function receive(PurchaseOrder $order, array $h, array $lines, User $by): Grn
    {
        $date = Carbon::parse($h['grn_date'])->startOfDay();
        $gate = Carbon::parse($h['gate_date'])->startOfDay();
        $this->check($order, $h, $date, $gate);
        $lines = array_filter($lines, fn ($l) => (float) ($l['qty'] ?? 0) > 0);
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Kindly enter the qty.']);
        }

        return DB::transaction(function () use ($order, $h, $lines, $by, $date) {
            $poLines = $order->lines()->lockForUpdate()->get()->keyBy('line_no');
            $no = $this->nextNumber($date, $order->unit);
            $tax = (float) $order->cgst + (float) $order->sgst + (float) $order->igst;
            $grn = new Grn(['grn_date' => $date, 'order_id' => $order->id, 'po_no' => $order->po_no, 'po_date' => $order->po_date, 'po_type' => $order->po_type,
                'supplier_id' => $order->supplier_id, 'supplier_name' => $order->supplier->name, 'invoice_no' => trim($h['invoice_no']), 'invoice_date' => $h['invoice_date'],
                'gate_no' => trim($h['gate_no']), 'gate_date' => $h['gate_date'], 'transporter_id' => ($h['transporter_id'] ?? '') ?: null, 'lr_no' => ($h['lr_no'] ?? '') ?: null,
                'stores_remarks' => ($h['stores_remarks'] ?? '') ?: null, 'currency_id' => $order->currency_id, 'created_by_code' => $by->empcode ?: $by->username]);
            $grn->forceFill(['unit' => $order->unit, 'grn_no' => $no, 'status' => Grn::AWAITING_QA])->save();

            $total = 0.0;
            foreach ($lines as $l) {
                $po = $poLines[(int) $l['line_no']] ?? throw ValidationException::withMessages(['lines' => 'PO changed. Kindly reopen it.']);
                $qty = round((float) $l['qty'], 3);
                $pending = (float) $po->qty - (float) $po->received_qty;
                if ($qty > $pending) {
                    throw ValidationException::withMessages(["lines.{$po->line_no}.qty" => 'Received quantity should be less or equal to pending qty.']);
                }
                $subcontract = in_array($order->po_type, config('fcc_stores.subcontract_po_types'), true);
                if ($subcontract && $qty > $this->dcs->receivable($order->base_no, $po->line_no) + 0.0005) {
                    throw ValidationException::withMessages(["lines.{$po->line_no}.qty" => 'Received quantity is more than the DC quantity sent to the sub-contractor.']);
                }
                $batch = trim((string) ($l['batch_no'] ?? ''));
                if (! in_array($order->po_type, config('fcc_stores.misc_po_types'), true) && strtoupper((string) $po->uom) !== 'MM') {
                    $batch = self::castingNumber(self::financialYear($date), substr($no, 5), $po->line_no, (int) $qty);
                }
                $grn->lines()->create(['line_no' => $po->line_no, 'part_number' => $po->part_number, 'description' => $po->description, 'uom' => $po->uom, 'batch_no' => $batch ?: null,
                    'qty_received' => $qty, 'unit_value' => $po->unit_value, 'tax_unit_value' => round((float) $po->unit_value * $tax / 100, 4),
                    'weight' => ($l['weight'] ?? '') !== '' ? $l['weight'] ?? null : null, 'hs_code' => ($l['hs_code'] ?? '') ?: null]);
                $po->forceFill(['received_qty' => round((float) $po->received_qty + $qty, 3)])->save();
                if ($subcontract) {
                    $this->dcs->bookGrn($order->base_no, $po->line_no, $qty);
                }
                $total += $qty * (float) $po->unit_value;
            }
            $grn->forceFill(['total_value' => round($total, 2)])->save();
            self::syncOrderStatus($order);

            return $grn->fresh('lines');
        });
    }

    /** PO is closed when nothing is left to receive, and reopens when Quality sends quantity back (desktop POStatus 0/1/5). */
    public static function syncOrderStatus(PurchaseOrder $order): void
    {
        if (! in_array($order->status, ['open', 'closed'], true)) {
            return;
        }
        $pending = $order->lines()->whereColumn('received_qty', '<', 'qty')->exists();
        $order->forceFill(['status' => $pending ? 'open' : 'closed'])->save();
    }

    private function check(PurchaseOrder $order, array $h, Carbon $date, Carbon $gate): void
    {
        if ($order->status !== 'open' || ! in_array($order->approval_status, [PurchaseOrder::APPROVED, PurchaseOrder::SENT], true)) {
            throw ValidationException::withMessages(['po' => 'Invalid PO: only an open, approved PO can receive goods.']);
        }
        if ($order->po_date->gt($date)) {
            throw ValidationException::withMessages(['grn_date' => 'GRN date should be greater than PO date.']);
        }
        $this->stock->assertDateOpen($order->unit, $date, 'grn_date');
        if ($gate->gt($date)) {
            throw ValidationException::withMessages(['gate_date' => 'Kindly enter the valid gate entry date.']);
        }
        if (($block = $order->supplier->orderBlock()) !== null) {
            throw ValidationException::withMessages(['po' => $block]);
        }
        if (Carbon::parse($h['invoice_date'])->gt(now()->endOfDay())) {
            throw ValidationException::withMessages(['invoice_date' => 'Kindly enter valid Invoice / DC date.']);
        }
        $fyStart = Carbon::create(2000 + self::financialYear($date), 4, 1);
        $repeat = Grn::query()->where('supplier_id', $order->supplier_id)->where('invoice_no', trim($h['invoice_no']))
            ->whereBetween('grn_date', [$fyStart, $fyStart->copy()->addYear()->subDay()])->exists();
        if ($repeat) {
            throw ValidationException::withMessages(['invoice_no' => 'DC / invoice number must be unique for each supplier during the financial year.']);
        }
    }
}

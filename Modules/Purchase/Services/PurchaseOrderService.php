<?php

namespace Modules\Purchase\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Sales\Support\Money;

/**
 * Purchase orders with the desktop "Purchase Order" checks (buttonPlacePO / amend) and the
 * approval screen (Poapproval: approve, then download / send to the supplier).
 */
class PurchaseOrderService
{
    /** Header fields a user enters. */
    public const FIELDS = [
        'po_date', 'po_type', 'po_for', 'shop_order_no', 'nature_of_purchase', 'supplier_id', 'quote_ref', 'quote_date', 'currency_id',
        'ship_company', 'ship_address1', 'ship_address2', 'ship_city', 'ship_state', 'ship_pincode', 'ship_country',
        'price_basis_id', 'price_basis_location', 'payment_terms_id', 'insurance_id', 'freight_id', 'freight_value', 'packing_id', 'packing_value',
        'freight_forwarder', 'despatch_instruction', 'special_instruction', 'place_of_delivery', 'mode_of_transport', 'test_certificate',
        'cgst', 'sgst', 'igst', 'tcs', 'notes', 'development', 'sample_order', 'new_product_development', 'premium_po', 'direct_p_part',
    ];

    public function __construct(private LookupService $lookups, private SubcontractService $subcontract) {}

    /**
     * Desktop PO number: "P" + financial year (April to March) + 5-digit running number for the
     * year + the PO type letter, e.g. P2600123A; an amendment adds -01, -02 ...
     */
    public function nextNumber(CarbonInterface $poDate, int $poType): string
    {
        $fy = $poDate->month <= 3 ? $poDate->year - 1 : $poDate->year;
        $prefix = 'P'.str_pad((string) ($fy % 100), 2, '0', STR_PAD_LEFT);
        $max = DB::table('pur_orders')->where('base_no', 'like', $prefix.'%')->distinct()->pluck('base_no')
            ->map(fn ($no) => substr($no, 3, 5))->filter(fn ($n) => ctype_digit($n))->map(fn ($n) => (int) $n)->max();

        return $prefix.str_pad((string) ((int) $max + 1), 5, '0', STR_PAD_LEFT).config("fcc_purchase.po_types.{$poType}.1");
    }

    /**
     * Place a new PO; it goes for approval.
     *
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     * @param  array{gst_na?: bool, below_mov?: bool}  $confirm
     */
    public function place(array $header, array $lines, array $confirm, User $by, int $unit): PurchaseOrder
    {
        $supplier = $this->check($header, $lines, $confirm);
        $this->subcontract->check($header, $lines);

        return Cache::lock('purchase:po-number', 15)->block(10, fn () => DB::transaction(function () use ($header, $lines, $by, $unit) {
            $no = $this->nextNumber(Carbon::parse($header['po_date']), (int) $header['po_type']);
            $order = new PurchaseOrder;
            $order->fill(array_intersect_key($header, array_flip(self::FIELDS)));
            $order->forceFill(['unit' => $unit, 'po_no' => $no, 'base_no' => $no, 'amendment_no' => 0, 'status' => 'open',
                'approval_status' => PurchaseOrder::REQUESTED, 'created_by' => $by->id, 'created_by_code' => $by->empcode ?: $by->username])->save();
            $this->writeLines($order, $lines);
            $this->subcontract->sync($order);

            return $order->fresh('lines');
        }));
    }

    /** Change a PO that is not approved yet. */
    public function update(PurchaseOrder $order, array $header, array $lines, array $confirm): PurchaseOrder
    {
        if (! $order->editable()) {
            throw ValidationException::withMessages(['po' => 'This PO is approved; amend it to make changes.']);
        }
        $header['po_type'] = $order->po_type; // the type is part of the PO number
        $this->check($header, $lines, $confirm);
        $this->subcontract->check($header, $lines, $order->base_no);

        return DB::transaction(function () use ($order, $header, $lines) {
            $order->fill(array_intersect_key($header, array_flip(self::FIELDS)))->save();
            $order->lines()->delete();
            $this->writeLines($order, $lines);
            $this->subcontract->sync($order);

            return $order->fresh('lines');
        });
    }

    /** Amend an approved PO: a new PO number with the next -NN, approval again; the old one is kept as "amended". */
    public function amend(PurchaseOrder $order, array $header, array $lines, array $confirm, string $reason, User $by, ?int $reasonCode = null): PurchaseOrder
    {
        if (! $order->amendable()) {
            throw ValidationException::withMessages(['po' => 'Only an approved PO can be amended.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['amend_reason' => 'Kindly select the reason for the amendment.']);
        }
        $header['po_type'] = $order->po_type;
        $this->check($header, $lines, $confirm);
        $this->subcontract->check($header, $lines, $order->base_no);

        return DB::transaction(function () use ($order, $header, $lines, $reason, $by, $reasonCode) {
            $next = (int) PurchaseOrder::where('base_no', $order->base_no)->max('amendment_no') + 1;
            $new = new PurchaseOrder;
            $new->fill(array_intersect_key($header, array_flip(self::FIELDS)) + ['amend_reason' => trim($reason), 'amend_reason_code' => $reasonCode,
                'amend_flags' => $this->amendFlags($order, $header, $lines)]);
            $new->forceFill(['unit' => $order->unit, 'po_no' => $order->base_no.'-'.str_pad((string) $next, 2, '0', STR_PAD_LEFT), 'base_no' => $order->base_no,
                'amendment_no' => $next, 'amended_on' => now()->toDateString(), 'status' => 'open', 'approval_status' => PurchaseOrder::REQUESTED,
                'created_by' => $by->id, 'created_by_code' => $by->empcode ?: $by->username])->save();
            $this->writeLines($new, $lines);
            // What was already received stays received on the amendment (desktop keeps PartBalQty)
            $received = $order->lines()->get(['line_no', 'part_number', 'received_qty'])->keyBy(fn ($l) => $l->line_no.'|'.$l->part_number);
            foreach ($new->lines()->get() as $line) {
                if ((float) ($received[$line->line_no.'|'.$line->part_number]->received_qty ?? 0) > 0) {
                    $line->forceFill(['received_qty' => $received[$line->line_no.'|'.$line->part_number]->received_qty])->save();
                }
            }
            $order->forceFill(['status' => 'amended'])->save();
            $this->subcontract->sync($new);

            return $new->fresh('lines');
        });
    }

    /**
     * What an amendment changes (desktop Pur_POAmendHistory QtyFlag, PriceFlag, DelDateFlag, PONotesFlag, TndCFlag).
     *
     * @return list<string>
     */
    public function amendFlags(PurchaseOrder $order, array $header, array $lines): array
    {
        $old = $order->lines()->get()->keyBy('part_number');
        $flags = [];
        foreach ($lines as $l) {
            $o = $old[$l['part_number']] ?? null;
            if ($o === null || (float) $o->qty !== (float) $l['qty']) {
                $flags['qty'] = true;
            }
            if ($o !== null && (float) $o->unit_value !== (float) $l['unit_value']) {
                $flags['price'] = true;
            }
            if ($o !== null && $o->due_date->format('Y-m-d') !== (string) $l['due_date']) {
                $flags['delivery_date'] = true;
            }
        }
        if (count($lines) !== $old->count()) {
            $flags['qty'] = true;
        }
        if (trim((string) ($header['notes'] ?? '')) !== trim((string) $order->notes)) {
            $flags['notes'] = true;
        }
        foreach (['price_basis_id', 'price_basis_location', 'payment_terms_id', 'insurance_id', 'freight_id', 'packing_id', 'freight_forwarder', 'despatch_instruction',
            'special_instruction', 'place_of_delivery', 'mode_of_transport', 'test_certificate', 'cgst', 'sgst', 'igst', 'tcs'] as $field) {
            if ((string) ($header[$field] ?? '') !== (string) ($order->{$field} ?? '') && ! (is_numeric($header[$field] ?? null) && (float) $header[$field] === (float) $order->{$field})) {
                $flags['terms'] = true;
            }
        }

        return array_keys($flags);
    }

    public function approve(PurchaseOrder $order, User $by): PurchaseOrder
    {
        if ($order->status !== 'open' || $order->approval_status !== PurchaseOrder::REQUESTED) {
            throw ValidationException::withMessages(['po' => 'PO already approved.']);
        }
        $order->forceFill(['approval_status' => PurchaseOrder::APPROVED, 'approved_by' => $by->id, 'approved_by_code' => $by->empcode ?: null, 'approved_at' => now()])->save();

        return $order;
    }

    /** Desktop "Download": the approved PO is sent to the supplier. */
    public function send(PurchaseOrder $order, User $by): PurchaseOrder
    {
        if ($order->status !== 'open' || $order->approval_status !== PurchaseOrder::APPROVED) {
            throw ValidationException::withMessages(['po' => $order->approval_status === PurchaseOrder::SENT ? 'PO already sent.' : 'Approve the PO before sending it.']);
        }
        $order->forceFill(['approval_status' => PurchaseOrder::SENT, 'sent_by' => $by->id, 'sent_at' => now()])->save();

        return $order;
    }

    /** INR value of a PO, for the approval warning above 5 lakhs. */
    public function valueInInr(PurchaseOrder $order): float
    {
        $rate = (float) ($this->lookups->metaField('currency', 'sales_rate')[$order->currency_id] ?? 1) ?: 1;
        $code = $this->lookups->metaField('currency', 'code')[$order->currency_id] ?? 'INR';

        return (float) $order->total_value * ($code === 'INR' ? 1 : $rate);
    }

    /**
     * The desktop checks before a PO is placed or changed.
     *
     * @return Supplier the PO's supplier
     */
    private function check(array $h, array $lines, array $confirm): Supplier
    {
        $errors = [];
        $type = config('fcc_purchase.po_types.'.($h['po_type'] ?? ''));
        $supplier = Supplier::find($h['supplier_id'] ?? null);
        if ($supplier === null) {
            $errors['form.supplier_id'] = 'Supplier code should not be empty.';
        } elseif (($block = $supplier->orderBlock()) !== null) {
            $errors['form.supplier_id'] = $block;
        }
        if ($type === null) {
            $errors['form.po_type'] = 'Select the PO type.';
        }
        if (trim((string) ($h['quote_ref'] ?? '')) === '') {
            $errors['form.quote_ref'] = 'Quote reference should not be empty.';
        }

        $currency = $this->lookups->metaField('currency', 'code')[$h['currency_id'] ?? 0] ?? null;
        if ($currency === null) {
            $errors['form.currency_id'] = 'Currency should not be empty.';
        } elseif ($type !== null && $type[2] === 'domestic' && $currency !== 'INR') {
            $errors['form.currency_id'] = 'Currency should be INR for a domestic purchase order.';
        } elseif ($type !== null && $type[2] === 'import' && $currency === 'INR') {
            $errors['form.currency_id'] = 'Currency should not be INR for an import purchase order.';
        }

        if ($type !== null && $type[2] === 'domestic') {
            [$c, $s, $i] = [(float) ($h['cgst'] ?? 0), (float) ($h['sgst'] ?? 0), (float) ($h['igst'] ?? 0)];
            if ($c === 0.0 && $s === 0.0 && $i === 0.0) {
                if (! ($confirm['gst_na'] ?? false)) {
                    $errors['confirm.gst_na'] = 'All GST are not applicable: tick to confirm.';
                }
            } elseif ($c !== $s || ($i > 0 && ($c > 0 || $s > 0))) {
                $errors['form.cgst'] = 'Invalid SGST or CGST or IGST: give CGST and SGST (equal) or IGST.';
            }
        }

        $date = isset($h['po_date']) ? Carbon::parse($h['po_date'])->startOfDay() : null;
        if ($lines === []) {
            $errors['lines'] = 'Select any part number.';
        } elseif (count($lines) > config('fcc_purchase.max_lines')) {
            $errors['lines'] = 'More than '.config('fcc_purchase.max_lines').' line items selected.';
        }
        $known = DB::table('bom_part_numbers')->whereIn('part_number', array_column($lines, 'part_number'))->pluck('part_number')->flip();
        $total = '0';
        foreach (array_values($lines) as $n => $line) {
            if (! isset($known[$line['part_number'] ?? ''])) {
                $errors["lines.{$n}.part_number"] = 'Not in the part number master.';
            }
            if (! is_numeric($line['qty'] ?? null) || $line['qty'] <= 0) {
                $errors["lines.{$n}.qty"] = 'PO qty should be greater than 0.';
            }
            if (! is_numeric($line['unit_value'] ?? null) || $line['unit_value'] <= 0) {
                $errors["lines.{$n}.unit_value"] = 'Part unit value should not be zero.';
            }
            if (empty($line['due_date']) || ($date && Carbon::parse($line['due_date'])->startOfDay()->lte($date))) {
                $errors["lines.{$n}.due_date"] = 'Due date should be greater than the PO date.';
            }
            if (is_numeric($line['qty'] ?? null) && is_numeric($line['unit_value'] ?? null)) {
                $total = Money::sum([$total, Money::lineValue((string) $line['qty'], (string) $line['unit_value'], '0')]);
            }
        }
        if ($supplier && $supplier->min_order_value !== null && bccomp($total, (string) $supplier->min_order_value, 2) < 0 && ! ($confirm['below_mov'] ?? false)) {
            $errors['confirm.below_mov'] = 'Total PO value is less than the minimum order value of the supplier ('.Money::format((string) $supplier->min_order_value).'): tick to continue.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $supplier;
    }

    private function writeLines(PurchaseOrder $order, array $lines): void
    {
        $parts = array_column($lines, 'part_number');
        $descriptions = DB::table('bom_part_numbers')->whereIn('part_number', $parts)->get(['part_number', 'description', 'uom'])->keyBy('part_number');
        // Weight-based price of the supplier's price list (desktop VenInvPartMaster Weight, Rateperkg)
        $rates = DB::table('pur_supplier_prices')->where('supplier_id', $order->supplier_id)->whereIn('part_number', $parts)->where('rate_per_kg', '>', 0)
            ->get(['part_number', 'weight', 'rate_per_kg'])->keyBy('part_number');
        // Direct P part: the raw material the supplier buys = the part's BOM tree items (desktop POMpartdirect)
        $rawMaterials = $order->direct_p_part ? DB::table('bom_tree_items')->whereIn('parent_part_number', $parts)->whereColumn('child_part_number', '!=', 'parent_part_number')
            ->orderBy('order_by')->get(['parent_part_number', 'child_part_number'])->groupBy('parent_part_number') : collect();
        $total = '0';
        foreach (array_values($lines) as $n => $line) {
            $value = Money::lineValue((string) $line['qty'], (string) $line['unit_value'], '0');
            $total = Money::sum([$total, $value]);
            $order->lines()->create([
                'line_no' => $n + 1, 'part_number' => $line['part_number'], 'qty' => $line['qty'], 'unit_value' => $line['unit_value'], 'total_value' => $value,
                'due_date' => $line['due_date'], 'description' => $descriptions[$line['part_number']]->description ?? null, 'uom' => $descriptions[$line['part_number']]->uom ?? null,
                'weight' => $rates[$line['part_number']]->weight ?? null, 'rate_per_kg' => $rates[$line['part_number']]->rate_per_kg ?? null,
                'rm_part_numbers' => ($rm = $rawMaterials->get($line['part_number'])) ? $rm->pluck('child_part_number')->unique()->values()->all() : null,
            ]);
        }
        $order->forceFill(['total_value' => $total])->save();
    }
}

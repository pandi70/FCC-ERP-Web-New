<?php

namespace Modules\Sales\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\Quote;
use Modules\Sales\Models\WorkOrder;

/**
 * Order acknowledgement = work order creation (CR Rev 4.4, 2.3 OrderAcknowledgementNew).
 * New mode generates the WO number; modify mode keeps it and records PO changes.
 */
class WorkOrderService
{
    /** OA fields that may not change once the contract review is complete or approved. */
    private const FROZEN_AFTER_CR = ['customer_id', 'end_user_id', 'wo_type_id', 'valve_qty', 'spare_qty', 'total_value', 'currency_id'];

    public function __construct(private SalesNumbers $numbers) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $by, int $unit, ?Quote $quote = null): WorkOrder
    {
        if ($quote !== null) {
            $this->assertQuoteUsable($quote);
        }

        return DB::transaction(function () use ($data, $by, $unit, $quote) {
            $wo = new WorkOrder($data);
            $wo->unit = $unit;
            $wo->wo_no = $this->numbers->workOrder((int) $data['wo_type_id']);
            $wo->issue_no = 1;
            $wo->issue_date ??= now()->toDateString();
            $wo->quote_id = $quote?->id;
            $wo->status ??= 'open';
            $wo->created_by = $by->id;
            $wo->updated_by = $by->id;
            $wo->save();

            $quote?->forceFill(['work_order_id' => $wo->id])->save();

            return $wo;
        });
    }

    /**
     * Modify mode. A changed customer PO keeps the old one in the PO history
     * (WOCustPOHistory). With $reissue the OA issue number goes up for re-sending.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(WorkOrder $wo, array $data, User $by, bool $reissue = false): WorkOrder
    {
        if ($wo->status === 'cancelled') {
            throw ValidationException::withMessages(['status' => "{$wo->wo_no} is cancelled."]);
        }

        $cr = $wo->contractReview;
        if ($cr !== null && in_array($cr->stage, [ContractReview::COMPLETED, ContractReview::APPROVED], true)) {
            foreach (self::FROZEN_AFTER_CR as $field) {
                $new = $data[$field] ?? null;
                $old = $wo->getAttribute($field);
                $changed = is_numeric($new) && is_numeric($old)
                    ? bccomp((string) $new, (string) $old, 4) !== 0   // 100.5 equals 100.50
                    : (string) $new !== (string) $old;
                if (array_key_exists($field, $data) && $changed) {
                    throw ValidationException::withMessages([$field => 'The contract review is complete or approved. Amend the contract review before changing customer, WO type, quantities, value or currency.']);
                }
            }
        }
        if ($wo->lines()->exists()) {
            $this->assertQuantitiesCoverSerials($wo, (int) ($data['valve_qty'] ?? $wo->valve_qty), (int) ($data['spare_qty'] ?? $wo->spare_qty));
        }
        unset($data['wo_type_id']); // the type is part of the WO number

        return DB::transaction(function () use ($wo, $data, $by, $reissue) {
            $poChanged = (isset($data['customer_po_no']) && $data['customer_po_no'] !== $wo->customer_po_no)
                || (isset($data['customer_po_date']) && $data['customer_po_date'] !== $wo->customer_po_date?->toDateString());
            if ($poChanged) {
                $wo->poHistory()->create([
                    'po_no' => $wo->customer_po_no, 'po_date' => $wo->customer_po_date,
                    'po_receipt_date' => $wo->po_receipt_date, 'changed_by' => $by->id,
                ]);
            }

            $wo->fill($data);
            if ($reissue) {
                $wo->issue_no = $wo->issue_no + 1;
                $wo->issue_date = now()->toDateString();
            }
            $wo->updated_by = $by->id;
            $wo->save();

            return $wo;
        });
    }

    public function cancel(WorkOrder $wo, User $by): WorkOrder
    {
        if ($wo->contractReview?->stage === ContractReview::APPROVED) {
            throw ValidationException::withMessages(['status' => 'An order with an approved contract review cannot be cancelled here.']);
        }
        $wo->forceFill(['status' => 'cancelled', 'cancelled_by' => $by->id, 'cancelled_at' => now(), 'updated_by' => $by->id])->save();
        $wo->quote?->forceFill(['work_order_id' => null])->save();

        return $wo;
    }

    private function assertQuoteUsable(Quote $quote): void
    {
        if ($quote->is_draft) {
            throw ValidationException::withMessages(['quote_id' => 'A draft quote cannot be ordered. Save the quote first.']);
        }
        if ($quote->work_order_id !== null) {
            throw ValidationException::withMessages(['quote_id' => "Quote {$quote->quote_no} already has work order {$quote->workOrder?->wo_no}."]);
        }
    }

    private function assertQuantitiesCoverSerials(WorkOrder $wo, int $valveQty, int $spareQty): void
    {
        $valves = (int) $wo->lines()->where('kind', 'valve')->count();
        $spares = (int) $wo->lines()->whereIn('kind', ['spare', 'service'])->sum('quantity');
        if ($valveQty !== $valves || $spareQty !== $spares) {
            throw ValidationException::withMessages(['valve_qty' => "Serial numbers already exist for {$valves} valve(s) and {$spares} spare(s). Change the serial numbers in the contract review first."]);
        }
    }
}

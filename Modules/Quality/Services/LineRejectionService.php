<?php

namespace Modules\Quality\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Stores\Services\IssueService;
use Modules\Stores\Services\StockService;

/**
 * Line Rejection (desktop linerejection.frm). A part refused on the line or found bad in stock leaves stock when raised.
 * Quality then decides how much is reworked, scrapped, sent on a DC or used as it is. Only "use as is" returns to stock here.
 */
class LineRejectionService
{
    public const PURCHASE_FIELDS = ['sup_replace' => 'Supplier replacement', 'rw_in_house' => 'Rework in house', 'rw_supplier' => 'Rework at supplier', 'ret_rm_supplier' => 'Return RM to supplier',
        'rm_scrap' => 'RM scrap', 'ret_mc_supplier' => 'Return machined to supplier', 'app_concession' => 'Approval / concession'];

    public const DECISION_FIELDS = ['qty_rework' => 'Rework in house', 'qty_scrap' => 'Scrap', 'qty_nrdc' => 'Non-returnable DC', 'qty_dc_return' => 'Returnable DC', 'qty_use_as_is' => 'Use as is'];

    public const CAUSE_FIELDS = ['cause_purchase' => 'Purchase / RM defect', 'cause_quality' => 'Quality / process', 'cause_assembly' => 'Assembly handling'];

    public function __construct(private StockService $stock, private IssueService $issues) {}

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }

    /** @param array<string, mixed> $h source (A, S), lr_date, part_number, qty, batch_no, remarks, issue_line_id (assembly) */
    public function raise(int $unit, array $h, User $by): object
    {
        $date = Carbon::parse($h['lr_date'])->startOfDay();
        $this->stock->assertDateOpen($unit, $date, 'lr_date');
        $last = DB::table('str_line_rejections')->where('unit', $unit)->max('lr_date');
        if ($last !== null && Carbon::parse($last)->gt($date)) {
            throw ValidationException::withMessages(['lr_date' => 'Rejection date should be greater than the previous LR date.']);
        }
        $qty = round((float) ($h['qty'] ?? 0), 3);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Invalid quantity.']);
        }
        if (trim((string) ($h['remarks'] ?? '')) === '') {
            throw ValidationException::withMessages(['remarks' => 'Remarks should not be empty.']);
        }
        $assembly = ($h['source'] ?? 'S') === 'A';
        $line = null;
        $issue = null;
        if ($assembly) {
            $line = DB::table('str_issue_lines')->find($h['issue_line_id'] ?? 0);
            $issue = $line ? DB::table('str_issues')->where('id', $line->issue_id)->where('unit', $unit)->first() : null;
            if ($issue === null) {
                throw ValidationException::withMessages(['issue_line_id' => 'Invalid part number for this assembly order.']);
            }
            if (Carbon::parse($issue->issue_date)->gt($date)) {
                throw ValidationException::withMessages(['lr_date' => 'Rejection date should not be less than the issue date.']);
            }
            if (DB::table('str_return_note_lines as l')->join('str_return_notes as n', 'n.id', '=', 'l.return_note_id')->where('l.issue_line_id', $line->id)->where('n.accepted', false)->exists()) {
                throw ValidationException::withMessages(['issue_line_id' => 'Return note raised for this part number. Waiting in the stores screen.']);
            }
            if ($qty > (float) $line->qty - (float) $line->qty_returned - (float) $line->qty_line_rejected + 0.0005) {
                throw ValidationException::withMessages(['qty' => 'Check the assembly issue quantity.']);
            }
        }
        $part = $assembly ? $line->part_number : trim((string) ($h['part_number'] ?? ''));
        if (! DB::table('bom_part_numbers')->where('part_number', $part)->exists()) {
            throw ValidationException::withMessages(['part_number' => 'Invalid part number.']);
        }
        $code = $this->code($by);

        return DB::transaction(function () use ($unit, $h, $date, $qty, $assembly, $line, $issue, $part, $code) {
            $no = $this->issues->number('lr', 'LR', 4, 'str_line_rejections', 'lr_no', $unit);
            $value = $assembly ? (float) $line->unit_value : (float) DB::table('str_stock')->where('unit', $unit)->where('part_number', $part)->value('unit_value');
            $id = DB::table('str_line_rejections')->insertGetId(['unit' => $unit, 'lr_no' => $no, 'lr_date' => $date->toDateString(), 'source' => $assembly ? 'A' : 'S', 'iss_no' => $issue?->iss_no, 'issue_no' => $issue?->issue_no, 'issue_line_id' => $line?->id,
                'part_number' => $part, 'batch_no' => trim((string) ($h['batch_no'] ?? '')) ?: null, 'qty' => $qty, 'unit_value' => $value, 'rejected_by_code' => $code, 'remarks' => trim($h['remarks']), 'created_at' => now(), 'updated_at' => now()]);
            if ($assembly) {
                // The part is back to be issued again: the order line reopens
                DB::table('str_issue_lines')->where('id', $line->id)->increment('qty_line_rejected', $qty);
                $orderLine = DB::table('str_issue_order_lines')->where('iss_no', $issue->iss_no)->where('part_number', $part)->lockForUpdate()->first();
                if ($orderLine !== null) {
                    DB::table('str_issue_order_lines')->where('id', $orderLine->id)->update(['qty_issued' => round((float) $orderLine->qty_issued - $qty, 3), 'qty_rejected' => round((float) $orderLine->qty_rejected + $qty, 3)]);
                }
                $this->issues->syncSerial(DB::table('str_issue_orders')->where('iss_no', $issue->iss_no)->first());
            } else {
                $this->stock->post($unit, $part, 'line_rejection', 0, $qty, $date, ['doc_no' => $no, 'by' => $code, 'remarks' => trim($h['remarks'])]);
            }

            return DB::table('str_line_rejections')->find($id);
        });
    }

    /** @param array<string, mixed> $h supplier_id, supplier_ref, purchase_remarks and PURCHASE_FIELDS */
    public function purchaseReview(int $id, array $h, User $by): void
    {
        $lr = DB::table('str_line_rejections')->find($id) ?? abort(404);
        if (! DB::table('pur_suppliers')->where('id', $h['supplier_id'] ?? 0)->exists()) {
            throw ValidationException::withMessages(['supplier_id' => 'Invalid supplier.']);
        }
        $values = [];
        foreach (array_keys(self::PURCHASE_FIELDS) as $field) {
            $values[$field] = max(0, round((float) ($h[$field] ?? 0), 3));
        }
        DB::table('str_line_rejections')->where('id', $lr->id)->update($values + ['supplier_id' => (int) $h['supplier_id'], 'supplier_ref' => trim((string) ($h['supplier_ref'] ?? '')) ?: null, 'purchase_remarks' => trim((string) ($h['purchase_remarks'] ?? '')) ?: null,
            'purchase_by_code' => $this->code($by), 'purchase_on' => now()->toDateString(), 'updated_at' => now()]);
    }

    /** @param array<string, mixed> $h qa_on, qa_remarks, DECISION_FIELDS and CAUSE_FIELDS */
    public function decide(int $id, array $h, User $by): void
    {
        $lr = DB::table('str_line_rejections')->find($id) ?? abort(404);
        $date = Carbon::parse($h['qa_on'])->startOfDay();
        $this->stock->assertDateOpen($lr->unit, $date, 'qa_on');
        if (Carbon::parse($lr->lr_date)->gt($date)) {
            throw ValidationException::withMessages(['qa_on' => 'Quality rejection date should not be less than the rejection date.']);
        }
        if (trim((string) ($h['qa_remarks'] ?? '')) === '') {
            throw ValidationException::withMessages(['qa_remarks' => 'Invalid remarks.']);
        }
        $values = [];
        foreach ([...array_keys(self::DECISION_FIELDS), ...array_keys(self::CAUSE_FIELDS)] as $field) {
            $values[$field] = max(0, round((float) ($h[$field] ?? 0), 3));
        }
        $total = array_sum(array_intersect_key($values, self::DECISION_FIELDS));
        if ($total > (float) $lr->qty + 0.0005) {
            throw ValidationException::withMessages(['decision' => 'Line rejection quantity should be greater than or equal to rework + scrap + NRDC + returnable DC + use as is.']);
        }
        foreach (['qty_rework' => 'rework_entered', 'qty_scrap' => 'scrap_entered', 'qty_nrdc' => 'nrdc_entered', 'qty_dc_return' => 'dc_return_entered'] as $field => $entered) {
            if ($values[$field] < (float) $lr->{$entered} - 0.0005) {
                throw ValidationException::withMessages(['decision' => "Stores has already acted on {$lr->{$entered}} of ".self::DECISION_FIELDS[$field].'.']);
            }
        }
        if (($values['qty_nrdc'] > 0 || $values['qty_dc_return'] > 0) && $lr->supplier_id === null) {
            throw ValidationException::withMessages(['decision' => 'Invalid supplier. Contact Purchase to update the supplier.']);
        }
        $code = $this->code($by);
        DB::transaction(function () use ($lr, $values, $date, $h, $code) {
            $change = round($values['qty_use_as_is'] - (float) $lr->qty_use_as_is, 3);
            if ($change != 0.0) {
                $this->stock->post($lr->unit, $lr->part_number, 'line_rejection', max(0, $change), max(0, -$change), $date, ['doc_no' => $lr->lr_no, 'by' => $code, 'remarks' => 'Use as is', 'unit_value' => (float) $lr->unit_value]);
            }
            DB::table('str_line_rejections')->where('id', $lr->id)->update($values + ['qa_on' => $date->toDateString(), 'qa_remarks' => trim($h['qa_remarks']), 'qa_by_code' => $code, 'updated_at' => now()]);
        });
    }

    /** Scrap Note: the rejected goods were already out of stock, so only the scrap count moves. */
    public function scrapNote(int $id, float $qty, User $by): void
    {
        $lr = DB::table('str_line_rejections')->find($id) ?? abort(404);
        if ($qty <= 0 || $qty > (float) $lr->qty_scrap - (float) $lr->scrap_entered + 0.0005) {
            throw ValidationException::withMessages(['scrap' => 'Scrap quantity is more than Quality decided.']);
        }
        DB::transaction(function () use ($lr, $qty) {
            DB::table('str_stock')->insertOrIgnore(['unit' => $lr->unit, 'part_number' => $lr->part_number]);
            DB::table('str_stock')->where('unit', $lr->unit)->where('part_number', $lr->part_number)->increment('scrap', $qty);
            DB::table('str_line_rejections')->where('id', $lr->id)->update(['scrap_entered' => round((float) $lr->scrap_entered + $qty, 3), 'updated_at' => now()]);
        });
    }
}

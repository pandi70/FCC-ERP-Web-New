<?php

namespace Modules\Bom\Services;

use App\Models\User;
use App\Support\NumberingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Deviation Authorization Request (VB6 DeviationAuthorizationRequest, DARApprovalList): a supplied part off its spec, approved in two stages. */
class DarService
{
    public function __construct(private NumberingService $numbers) {}

    /** DAR + year + unit + 4 digits, e.g. DAR2610001. */
    private function number(int $unit): string
    {
        $yy = now()->subMonths(3)->format('y');
        $prefix = "DAR{$yy}{$unit}";
        $used = DB::table('bom_dars')->where('dar_no', 'like', "{$prefix}%")->pluck('dar_no')->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0;
        $this->numbers->ensure("dar.{$yy}", $unit, $used + 1, 4, $prefix);

        return $this->numbers->next("dar.{$yy}", $unit);
    }

    /** @param array<string, mixed> $v */
    public function raise(int $unit, array $v, User $by): string
    {
        $po = trim((string) ($v['po_no'] ?? ''));
        $order = $po === '' ? null : DB::table('pur_orders')->where('po_no', $po)->first();
        if ($order === null) {
            throw ValidationException::withMessages(['dar.po_no' => 'Invalid PO number.']);
        }
        $part = trim((string) ($v['part_number'] ?? ''));
        if (! DB::table('pur_order_lines')->where('order_id', $order->id)->where('part_number', $part)->exists()) {
            throw ValidationException::withMessages(['dar.part_number' => 'Invalid part number, not in the PO.']);
        }
        $grn = trim((string) ($v['grn_ref'] ?? ''));
        if ($grn !== '' && ! DB::table('str_grns as g')->join('str_grn_lines as l', 'l.grn_id', '=', 'g.id')->where('g.grn_no', $grn)->where('g.po_no', $po)->where('l.part_number', $part)->exists()) {
            throw ValidationException::withMessages(['dar.grn_ref' => 'Invalid part number, not present in the given GRN number.']);
        }
        if (! is_numeric($v['qty'] ?? null) || (float) $v['qty'] <= 0) {
            throw ValidationException::withMessages(['dar.qty' => 'Invalid deviation quantity.']);
        }
        $deviation = trim((string) ($v['deviation'] ?? ''));
        if ($deviation === '') {
            throw ValidationException::withMessages(['dar.deviation' => 'Kindly enter the deviation from specification.']);
        }

        return DB::transaction(function () use ($unit, $v, $po, $part, $grn, $deviation, $by) {
            $no = $this->number($unit);
            DB::table('bom_dars')->insert(['unit' => $unit, 'dar_no' => $no, 'dar_date' => now()->toDateString(), 'po_no' => $po, 'part_number' => $part, 'trace_no' => trim((string) ($v['trace_no'] ?? '')) ?: null,
                'qty' => (float) $v['qty'], 'ncr_no' => trim((string) ($v['ncr_no'] ?? '')) ?: null, 'grn_ref' => $grn ?: null, 'deviation' => mb_substr($deviation, 0, 500),
                'submitted_by_code' => $by->empcode ?: $by->username, 'created_at' => now(), 'updated_at' => now()]);

            return $no;
        });
    }

    /** The first approval, then the second, each approved or not with remarks of up to 75 characters. */
    public function decide(int $id, int $level, ?bool $approved, string $remarks, User $by): void
    {
        $dar = DB::table('bom_dars')->find($id) ?? abort(404);
        if (! in_array($level, [1, 2], true) || $dar->{"approved{$level}_on"} !== null) {
            throw ValidationException::withMessages(['decision' => 'This approval is already given.']);
        }
        if ($level === 2 && $dar->approved1_on === null) {
            throw ValidationException::withMessages(['decision' => 'The first approval is not given yet.']);
        }
        if (trim($remarks) === '') {
            throw ValidationException::withMessages(['decision' => "Remarks{$level} should not be empty."]);
        }
        if (mb_strlen(trim($remarks)) > 75) {
            throw ValidationException::withMessages(['decision' => 'Not more than seventy five characters.']);
        }
        if ($approved === null) {
            throw ValidationException::withMessages(['decision' => 'Select either Approved or Not Approved.']);
        }
        DB::table('bom_dars')->where('id', $id)->update(["approved{$level}" => $approved, "approved{$level}_by_code" => $by->empcode ?: $by->username, "approved{$level}_on" => now()->toDateString(),
            "remarks{$level}" => trim($remarks), 'updated_at' => now()]);
    }
}

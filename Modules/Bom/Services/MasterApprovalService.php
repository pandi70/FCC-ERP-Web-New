<?php

namespace Modules\Bom\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Bom\Support\BomMasters;

/**
 * Approval of part codes, material codes and part numbers (desktop IssueForApproval /
 * ReturnforCorrection / Approved): awaiting -> approved, or returned for correction.
 */
class MasterApprovalService
{
    public function approve(string $master, int $id, User $by): void
    {
        // Desktop PartNumberCreation: "Same user cannot approve the Part Number"
        if ($master === 'part-numbers') {
            $record = DB::table('bom_part_numbers')->find($id);
            $who = $by->empcode ?: $by->username;
            if ($record !== null && $who !== null && in_array($who, [$record->created_by_code, $record->modified_by_code], true)) {
                throw ValidationException::withMessages(['approval' => 'Same user cannot approve the part number.']);
            }
        }
        $this->update($master, $id, ['approval_status' => 'approved', 'return_reason' => null, 'approved_by' => $by->id, 'approved_at' => now()]);
    }

    public function returnForCorrection(string $master, int $id, string $reason, User $by): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give the reason for correction.']);
        }
        $this->update($master, $id, ['approval_status' => 'returned', 'return_reason' => trim($reason)]);
    }

    private function update(string $master, int $id, array $values): void
    {
        $def = BomMasters::definition($master);
        abort_unless($def['approval'] ?? false, 404);
        $record = DB::table($def['table'])->find($id) ?? abort(404);
        if ($record->approval_status !== 'awaiting') {
            throw ValidationException::withMessages(['approval' => "Only a {$def['singular']} awaiting approval can be approved or returned."]);
        }
        DB::table($def['table'])->where('id', $id)->update($values + ['updated_at' => now()]);
        activity('bom')->withProperties(['master' => $master, 'id' => $id] + $values)->log("{$def['singular']} {$values['approval_status']}");
    }
}

<?php

namespace Modules\Stores\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock moved between our own units. The old menu item was switched off and left no table or rules, so this is new:
 * stock leaves the sending unit when raised and enters the receiving unit when it accepts. A refusal puts it back.
 */
class UnitTransferService
{
    public function __construct(private StockService $stock, private IssueService $issues) {}

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }

    public function raise(int $fromUnit, int $toUnit, string $part, float $qty, string $remarks, User $by): object
    {
        $part = trim($part);
        if ($fromUnit === $toUnit || ! array_key_exists($toUnit, config('fcc.units'))) {
            throw ValidationException::withMessages(['to_unit' => 'Select the other unit.']);
        }
        if (! DB::table('bom_part_numbers')->where('part_number', $part)->exists()) {
            throw ValidationException::withMessages(['part_number' => 'Kindly enter a valid part number.']);
        }
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Kindly enter the quantity.']);
        }
        if (trim($remarks) === '') {
            throw ValidationException::withMessages(['remarks' => 'Kindly enter the remarks.']);
        }
        $today = now()->startOfDay();
        $this->stock->assertDateOpen($fromUnit, $today, 'date');

        return DB::transaction(function () use ($fromUnit, $toUnit, $part, $qty, $remarks, $today, $by) {
            $no = $this->issues->number('iut', 'IUT', 4, 'str_unit_transfers', 'transfer_no', $fromUnit);
            $value = (float) DB::table('str_stock')->where('unit', $fromUnit)->where('part_number', $part)->value('unit_value');
            $this->stock->post($fromUnit, $part, 'transfer', 0, $qty, $today, ['doc_no' => $no, 'by' => $this->code($by), 'remarks' => 'To '.config("fcc.units.{$toUnit}")]);
            $id = DB::table('str_unit_transfers')->insertGetId(['transfer_no' => $no, 'transfer_date' => $today->toDateString(), 'from_unit' => $fromUnit, 'to_unit' => $toUnit, 'part_number' => $part, 'qty' => $qty, 'unit_value' => $value,
                'remarks' => trim($remarks), 'raised_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('str_unit_transfers')->find($id);
        });
    }

    public function decide(int $id, bool $accept, User $by): void
    {
        $t = DB::table('str_unit_transfers')->find($id) ?? abort(404);
        if ((int) $t->status !== 0) {
            throw ValidationException::withMessages(['transfer' => 'Already decided.']);
        }
        $today = now()->startOfDay();
        $unit = $accept ? (int) $t->to_unit : (int) $t->from_unit;
        $this->stock->assertDateOpen($unit, $today, 'transfer');
        DB::transaction(function () use ($t, $accept, $unit, $today, $by) {
            $this->stock->post($unit, $t->part_number, 'transfer', (float) $t->qty, 0, $today, ['doc_no' => $t->transfer_no, 'by' => $this->code($by), 'unit_value' => (float) $t->unit_value, 'remarks' => $accept ? 'From '.config("fcc.units.{$t->from_unit}") : 'Refused by '.config("fcc.units.{$t->to_unit}")]);
            DB::table('str_unit_transfers')->where('id', $t->id)->update(['status' => $accept ? 1 : 2, 'decided_by_code' => $this->code($by), 'decided_on' => $today->toDateString(), 'updated_at' => now()]);
        });
    }
}

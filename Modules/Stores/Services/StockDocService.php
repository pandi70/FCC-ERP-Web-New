<?php

namespace Modules\Stores\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Inventory Accuracy, Change Part Number and End Bits. */
class StockDocService
{
    public function __construct(private StockService $stock, private IssueService $issues) {}

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }

    private function mustExist(string $part, string $field): void
    {
        if (! DB::table('bom_part_numbers')->where('part_number', $part)->exists()) {
            throw ValidationException::withMessages([$field => 'Kindly enter a valid part number.']);
        }
    }

    /** Set the stock to the counted quantity; the difference is recorded. */
    public function adjust(int $unit, string $part, float $counted, string $remarks, User $by): object
    {
        $part = trim($part);
        $this->mustExist($part, 'part_number');
        if (trim($remarks) === '') {
            throw ValidationException::withMessages(['remarks' => 'Kindly enter the remarks.']);
        }
        if ($counted < 0) {
            throw ValidationException::withMessages(['counted' => 'Kindly enter the store stock.']);
        }
        $today = now()->startOfDay();
        $this->stock->assertDateOpen($unit, $today, 'date');
        $diff = round($counted - $this->stock->balance($unit, $part), 3);
        if ($diff == 0.0) {
            throw ValidationException::withMessages(['counted' => 'Store stock matches the system stock.']);
        }

        return DB::transaction(function () use ($unit, $part, $diff, $remarks, $today, $by) {
            $no = $this->issues->number('adj', 'PH', 5, 'str_adjustments', 'adj_no', $unit);
            $this->stock->post($unit, $part, 'adjust', max(0, $diff), max(0, -$diff), $today, ['doc_no' => $no, 'by' => $this->code($by), 'remarks' => trim($remarks)]);
            $id = DB::table('str_adjustments')->insertGetId(['unit' => $unit, 'adj_no' => $no, 'adj_date' => $today->toDateString(), 'part_number' => $part, 'qty_in' => max(0, $diff), 'qty_out' => max(0, -$diff),
                'unit_value' => (float) DB::table('str_stock')->where('unit', $unit)->where('part_number', $part)->value('unit_value'), 'remarks' => trim($remarks), 'created_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('str_adjustments')->find($id);
        });
    }

    public function raiseChange(int $unit, string $from, string $to, float $fromQty, float $toQty, string $remarks, User $by): object
    {
        [$from, $to] = [trim($from), trim($to)];
        $this->mustExist($from, 'from_part');
        $this->mustExist($to, 'to_part');
        if ($from === $to) {
            throw ValidationException::withMessages(['to_part' => 'Part numbers should not be same.']);
        }
        if ($fromQty <= 0) {
            throw ValidationException::withMessages(['from_qty' => 'Kindly enter the valid qty.']);
        }
        if ($toQty <= 0) {
            throw ValidationException::withMessages(['to_qty' => 'To part number quantity should not be empty or 0.']);
        }
        if ($toQty > $fromQty) {
            throw ValidationException::withMessages(['to_qty' => 'To part number quantity should be less than or equal to from part number quantity.']);
        }
        if (trim($remarks) === '') {
            throw ValidationException::withMessages(['remarks' => 'Kindly enter the reason for the part number change.']);
        }
        if ($fromQty > $this->stock->balance($unit, $from)) {
            throw ValidationException::withMessages(['from_qty' => 'Not enough stock of the from part number.']);
        }
        $no = $this->issues->number('chg', 'CHG', 4, 'str_part_changes', 'chg_no', $unit);
        $id = DB::table('str_part_changes')->insertGetId(['unit' => $unit, 'chg_no' => $no, 'chg_date' => now()->toDateString(), 'from_part' => $from, 'to_part' => $to, 'from_qty' => $fromQty, 'to_qty' => $toQty, 'remarks' => trim($remarks),
            'raised_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('str_part_changes')->find($id);
    }

    /** Change Part Implementation: stock moves only now. */
    public function implementChange(int $id, User $by): void
    {
        $c = DB::table('str_part_changes')->find($id) ?? abort(404);
        if ($c->approved_on !== null) {
            throw ValidationException::withMessages(['change' => 'Already implemented.']);
        }
        $today = now()->startOfDay();
        $this->stock->assertDateOpen($c->unit, $today, 'change');
        DB::transaction(function () use ($c, $today, $by) {
            $value = (float) DB::table('str_stock')->where('unit', $c->unit)->where('part_number', $c->from_part)->value('unit_value');
            $this->stock->post($c->unit, $c->from_part, 'part_change', 0, (float) $c->from_qty, $today, ['doc_no' => $c->chg_no, 'by' => $this->code($by), 'remarks' => "To {$c->to_part}"]);
            $this->stock->post($c->unit, $c->to_part, 'part_change', (float) $c->to_qty, 0, $today, ['doc_no' => $c->chg_no, 'by' => $this->code($by), 'remarks' => "From {$c->from_part}", 'unit_value' => $value * (float) $c->from_qty / (float) $c->to_qty]);
            DB::table('str_part_changes')->where('id', $c->id)->update(['approved_by_code' => $this->code($by), 'approved_on' => $today->toDateString(), 'updated_at' => now()]);
        });
    }

    public function raiseEndBit(int $unit, string $part, float $qty, string $remarks, User $by): object
    {
        $part = trim($part);
        $this->mustExist($part, 'part_number');
        if ($qty <= 0 || $qty > $this->stock->balance($unit, $part)) {
            throw ValidationException::withMessages(['qty' => 'The end bit quantity must be within the store stock.']);
        }
        $no = $this->issues->number('eb', 'EB', 4, 'str_end_bits', 'eb_no', $unit);
        $id = DB::table('str_end_bits')->insertGetId(['unit' => $unit, 'eb_no' => $no, 'part_number' => $part, 'qty' => $qty, 'remarks' => trim($remarks) ?: null, 'raised_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('str_end_bits')->find($id);
    }

    public function decideEndBit(int $id, bool $approve, User $by): void
    {
        $e = DB::table('str_end_bits')->find($id) ?? abort(404);
        if ((int) $e->status !== 0) {
            throw ValidationException::withMessages(['end_bit' => 'Already decided.']);
        }
        $today = now()->startOfDay();
        if ($approve) {
            $this->stock->assertDateOpen($e->unit, $today, 'end_bit');
        }
        DB::transaction(function () use ($e, $approve, $today, $by) {
            if ($approve) {
                $this->stock->post($e->unit, $e->part_number, 'end_bit', 0, (float) $e->qty, $today, ['doc_no' => $e->eb_no, 'by' => $this->code($by), 'remarks' => $e->remarks]);
                DB::table('str_stock')->where('unit', $e->unit)->where('part_number', $e->part_number)->increment('scrap', (float) $e->qty);
            }
            DB::table('str_end_bits')->where('id', $e->id)->update(['status' => $approve ? 1 : 2, 'approved_by_code' => $this->code($by), 'approved_on' => $today->toDateString(), 'updated_at' => now()]);
        });
    }
}

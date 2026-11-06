<?php

namespace Modules\Stores\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place stock changes. Each change writes a movement and updates the balance in the same transaction,
 * so a balance can always be proved from its movements.
 */
class StockService
{
    /** First day of the month stock documents may be dated in (desktop Preferences.StockClDate). */
    public function openMonth(int $unit): Carbon
    {
        $month = DB::table('str_settings')->where('unit', $unit)->value('open_month');

        return $month ? Carbon::parse($month)->startOfMonth() : now()->startOfMonth();
    }

    /** Desktop chkdateinrange: a stock document must be in the open month and not in the future. */
    public function assertDateOpen(int $unit, CarbonInterface $date, string $field = 'date'): void
    {
        $open = $this->openMonth($unit);
        if ($date->lt($open)) {
            throw ValidationException::withMessages([$field => 'Stock is closed up to '.$open->copy()->subDay()->format('d-m-Y').'. Kindly enter a date in '.$open->format('M Y').'.']);
        }
        if ($date->gt($open->copy()->endOfMonth())) {
            throw ValidationException::withMessages([$field => $open->format('M Y').' stock is not closed yet. Kindly close it before entering later dates.']);
        }
        if ($date->gt(now()->endOfDay())) {
            throw ValidationException::withMessages([$field => 'Date is later than today. Kindly check.']);
        }
    }

    /** Move on to the next month (desktop Store Stock Closing). @return Carbon the new open month */
    public function closeMonth(int $unit): Carbon
    {
        $next = $this->openMonth($unit)->addMonthNoOverflow();
        if ($next->gt(now())) {
            throw ValidationException::withMessages(['close' => 'The month is not over yet.']);
        }
        DB::table('str_settings')->updateOrInsert(['unit' => $unit], ['open_month' => $next->toDateString(), 'updated_at' => now()]);

        return $next;
    }

    public function balance(int $unit, string $part): float
    {
        return (float) DB::table('str_stock')->where('unit', $unit)->where('part_number', $part)->value('on_hand');
    }

    /**
     * Post a stock change. $in and $out are positive quantities.
     *
     * @param  array{doc_no?: string, line?: int, unit_value?: float|string|null, remarks?: string, by?: string, import?: bool}  $o
     */
    public function post(int $unit, string $part, string $type, float $in, float $out, CarbonInterface $on, array $o = []): void
    {
        if ($in == 0.0 && $out == 0.0) {
            return;
        }
        DB::transaction(function () use ($unit, $part, $type, $in, $out, $on, $o) {
            DB::table('str_stock')->insertOrIgnore(['unit' => $unit, 'part_number' => $part, 'created_at' => now(), 'updated_at' => now()]);
            $stock = DB::table('str_stock')->where('unit', $unit)->where('part_number', $part)->lockForUpdate()->first();
            $balance = round((float) $stock->on_hand + $in - $out, 3);
            if ($balance < 0) {
                throw ValidationException::withMessages(['stock' => "Not enough stock of {$part}: {$stock->on_hand} on hand."]);
            }
            $unitValue = (float) ($o['unit_value'] ?? $stock->unit_value);
            DB::table('str_stock_movements')->insert(['unit' => $unit, 'part_number' => $part, 'moved_on' => $on->toDateString(), 'type' => $type, 'doc_no' => $o['doc_no'] ?? null,
                'doc_line' => $o['line'] ?? null, 'qty_in' => $in, 'qty_out' => $out, 'balance' => $balance, 'unit_value' => $unitValue, 'remarks' => $o['remarks'] ?? null,
                'created_by_code' => $o['by'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            $values = ['on_hand' => $balance, 'updated_at' => now()];
            if ($o['import'] ?? false) {
                $values['import_qty'] = max(0, round((float) $stock->import_qty + $in - $out, 3));
            }
            // Receipts move the weighted average rate; the month-end value closing refines it with landed cost
            if ($in > 0 && ($o['unit_value'] ?? null) !== null && $balance > 0) {
                $held = max(0, (float) $stock->on_hand);
                $values['unit_value'] = round(($held * (float) $stock->unit_value + $in * $unitValue) / ($held + $in), 4);
            }
            DB::table('str_stock')->where('id', $stock->id)->update($values);
        });
    }
}

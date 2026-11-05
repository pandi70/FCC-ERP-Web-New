<?php

namespace App\Support;

use App\Models\NumberSequence;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hands out document numbers (customer code, quote no, WO no ...).
 *
 * The counter row is locked for the length of the transaction, so two users
 * saving at the same moment can never receive the same number. This replaces
 * the desktop pattern of SELECT MAX(code)+1, which could hand out duplicates.
 */
class NumberingService
{
    /**
     * Take the next number. Call this inside the same DB transaction that saves
     * the document, so a failed save does not leave a gap in the sequence.
     */
    public function next(string $key, int $unit = 0): string
    {
        return DB::transaction(function () use ($key, $unit) {
            $sequence = NumberSequence::query()
                ->where('key', $key)
                ->where('unit', $unit)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                throw new RuntimeException("Number sequence [{$key}] for unit {$unit} has not been set up.");
            }

            $value = $sequence->next_value;
            $sequence->next_value = $value + 1;
            $sequence->save();

            return $this->format($sequence, $value);
        });
    }

    /**
     * Create the sequence if missing, and make sure it will never hand out a
     * number at or below $atLeast (used after importing legacy data).
     */
    public function ensure(string $key, int $unit = 0, int $atLeast = 1, int $padding = 0, string $prefix = ''): NumberSequence
    {
        return DB::transaction(function () use ($key, $unit, $atLeast, $padding, $prefix) {
            $sequence = NumberSequence::query()
                ->where('key', $key)
                ->where('unit', $unit)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                return NumberSequence::create([
                    'key' => $key,
                    'unit' => $unit,
                    'prefix' => $prefix,
                    'padding' => $padding,
                    'next_value' => max(1, $atLeast),
                ]);
            }

            if ($sequence->next_value < $atLeast) {
                $sequence->next_value = $atLeast;
                $sequence->save();
            }

            return $sequence;
        });
    }

    private function format(NumberSequence $sequence, int $value): string
    {
        return $sequence->prefix.str_pad((string) $value, $sequence->padding, '0', STR_PAD_LEFT);
    }
}

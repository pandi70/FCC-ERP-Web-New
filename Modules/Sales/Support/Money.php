<?php

namespace Modules\Sales\Support;

/**
 * Exact decimal arithmetic for money and quantities (bcmath on strings).
 * The desktop ERP stored these as float and lost precision on large values.
 */
final class Money
{
    private const SCALE = 6;

    public static function lineValue(string $qty, string $price, string $discountPct = '0'): string
    {
        $gross = bcmul(self::n($qty), self::n($price), self::SCALE);
        $factor = bcsub('1', bcdiv(self::n($discountPct), '100', self::SCALE), self::SCALE);

        return self::round(bcmul($gross, $factor, self::SCALE));
    }

    /** @param  array<int, string|int|float|null>  $values */
    public static function sum(array $values): string
    {
        $total = '0';
        foreach ($values as $value) {
            $total = bcadd($total, self::n((string) $value), self::SCALE);
        }

        return self::round($total);
    }

    /** Round half away from zero to 2 decimals. */
    public static function round(string $value, int $decimals = 2): string
    {
        $offset = '0.'.str_repeat('0', $decimals).'5';
        $value = str_starts_with($value, '-') ? bcsub($value, $offset, self::SCALE) : bcadd($value, $offset, self::SCALE);

        return bcadd($value, '0', $decimals);
    }

    /** Indian-style grouping for display, e.g. 12,34,567.50 */
    public static function format(string|int|float|null $value): string
    {
        $value = self::round(self::n((string) $value));
        $negative = str_starts_with($value, '-');
        [$int, $dec] = explode('.', ltrim($value, '-'));
        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest = substr($int, 0, -3);
            $int = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;
        }

        return ($negative ? '-' : '').$int.'.'.$dec;
    }

    private static function n(?string $value): string
    {
        $value = trim((string) $value);

        return is_numeric($value) ? $value : '0';
    }
}

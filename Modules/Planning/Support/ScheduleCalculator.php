<?php

namespace Modules\Planning\Support;

use DateTimeImmutable;

/**
 * Milestone dates of one serial number, from the desktop crandorderentryplan
 * (DatagridMain_Detail, buttonMS4BMS6B_Click). A row is an array with the dates as
 * 'Y-m-d' strings (null when unknown) and 'days' => [milestone code => days].
 *
 *   Forward from the PO receipt date:  MS-1 = PO receipt + MS-1 days, MS-2 = MS-1 + MS-2 days,
 *                                      MS-3 = MS-2 + MS-3 days, MS-4A (kit issue) = MS-3 + MS-4 days
 *   Reverse from the ex-works date:    MS-6B = ex-works, MS-5B = MS-6B - MS-6 days, MS-4B = MS-5B - MS-5 days
 *   Kit issue date of a kit lot:       MS-4BM given, MS-5B = MS-4BM + MS-5 days, MS-6B = MS-5B + MS-6 days
 *   Shipment date of a shipment lot:   MS-6BM given, total lead weeks = (MS-6BM - PO receipt) / 7, rounded
 */
final class ScheduleCalculator
{
    /** Days of a milestone: its own value, otherwise the sum of its sub-milestones. */
    public static function days(array $days, string $code): ?int
    {
        $own = $days[$code] ?? null;
        if ($own !== null && $own !== '') {
            return (int) $own;
        }
        $parts = config("fcc_planning_milestones.{$code}.2", []);
        $filled = array_filter(array_map(fn ($c) => $days[$c] ?? null, $parts), fn ($v) => $v !== null && $v !== '');

        return $filled === [] ? null : array_sum(array_map('intval', $filled));
    }

    /** Forward and reverse dates after an upload. */
    public static function plan(array $row): array
    {
        $d = $row['days'] ?? [];
        $row['ms1_date'] = self::add($row['po_receipt_date'] ?? null, self::days($d, 'MS-1'));
        $row['ms2_date'] = self::add($row['ms1_date'], self::days($d, 'MS-2'));
        $row['ms3_date'] = self::add($row['ms2_date'], self::days($d, 'MS-3'));
        $row['ms4a_date'] = self::add($row['ms3_date'], self::days($d, 'MS-4'));

        $row['ms6b_date'] = $row['exworks_date'] ?? null;
        $row['ms5b_date'] = self::add($row['ms6b_date'], self::negate(self::days($d, 'MS-6')));
        $row['ms4b_date'] = self::add($row['ms5b_date'], self::negate(self::days($d, 'MS-5')));

        return $row;
    }

    /** Kit issue date given for the row's kit lot (MS-4BM); production and shipment follow from it. */
    public static function kitIssue(array $row, string $date): array
    {
        $d = $row['days'] ?? [];
        $row['ms4bm_date'] = $date;
        $row['ms5b_date'] = self::add($date, self::days($d, 'MS-5'));
        $row['ms6b_date'] = self::add($row['ms5b_date'], self::days($d, 'MS-6'));

        return $row;
    }

    /** Shipment date given for the row's shipment lot (MS-6BM). */
    public static function shipment(array $row, string $date): array
    {
        $row['ms6bm_date'] = $date;
        $row['total_lead_weeks'] = self::leadWeeks($row['po_receipt_date'] ?? null, $date);

        return $row;
    }

    /** Weeks from PO receipt to shipment, rounded half away from zero (Math.Round AwayFromZero). */
    public static function leadWeeks(?string $from, ?string $to): ?int
    {
        if ($from === null || $to === null) {
            return null;
        }
        $days = (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a');

        return (int) round($days / 7, 0, PHP_ROUND_HALF_UP);
    }

    /** True when the forward kit issue date is after the date required to meet ex-works. */
    public static function late(array $row): bool
    {
        return ($row['ms4a_date'] ?? null) !== null && ($row['ms4b_date'] ?? null) !== null && $row['ms4a_date'] > $row['ms4b_date'];
    }

    private static function add(?string $date, ?int $days): ?string
    {
        return $date === null || $days === null ? null : (new DateTimeImmutable($date))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    private static function negate(?int $days): ?int
    {
        return $days === null ? null : -$days;
    }
}

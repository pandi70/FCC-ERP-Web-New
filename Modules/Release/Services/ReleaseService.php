<?php

namespace Modules\Release\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Stores\Services\IssueService;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Product Release (desktop "10.Product Release"): the MS dates of each serial, shipment lots, MS-6C rescheduling and the
 * FG-to-ship days. MS-5C = rescheduled MS-5C, else the web schedule's MS-5C, else MS-4C/4B + PPC lead days; MS-6C =
 * rescheduled MS-6C, else the web schedule's MS-6C, else MS-5C + shipment days (the PPC rule, see docs/PLAN-Assembly-Release.md).
 */
class ReleaseService
{
    /** WO type code: the letters ending the WO number (260001VD -> VD), which replaced the old EXP / DOM prefix. */
    public static function typeCode(string $wo): string
    {
        return preg_match('/([A-Z]+)$/i', trim($wo), $m) ? strtoupper($m[1]) : '';
    }

    /**
     * Serials with every date Product Release shows. Filters: wo, serial (exact), serials (list), spare (bool), released (manufactured + hold R + not cancelled).
     *
     * @param  array<string, mixed>  $f
     * @return Collection<int, object>
     */
    public function serials(int $unit, array $f = []): Collection
    {
        $rows = DB::table('mrp_serials as m')
            ->leftJoin('ppc_schedule_dates as d', 'd.serial_no', '=', 'm.serial_no')
            ->leftJoin('ppc_ms5c_reschedules as r5', fn ($j) => $j->on('r5.serial_no', '=', 'm.serial_no')->on('r5.wo_no', '=', 'm.wo_no'))
            ->leftJoin('rel_ms6c_reschedules as r6', 'r6.serial_no', '=', 'm.serial_no')
            ->leftJoin('rel_shipment_lots as sl', 'sl.serial_no', '=', 'm.serial_no')
            ->leftJoin('users as u', 'u.empcode', '=', 'sl.updated_by_code')
            ->leftJoin('work_order_lines as l', 'l.serial_no', '=', 'm.serial_no')
            ->leftJoin('manufacturing_schedule_lines as ms', 'ms.work_order_line_id', '=', 'l.id')
            ->leftJoin('work_orders as w', 'w.wo_no', '=', 'm.wo_no')->leftJoin('customers as cu', 'cu.id', '=', 'w.customer_id')
            ->where('m.unit', $unit)
            ->when(($f['wo'] ?? '') !== '', fn ($q) => $q->where('m.wo_no', $f['wo']))
            ->when(($f['serial'] ?? '') !== '', fn ($q) => $q->where('m.serial_no', $f['serial']))
            ->when(isset($f['serials']), fn ($q) => $q->whereIn('m.serial_no', $f['serials']))
            ->when(isset($f['spare']), fn ($q) => $q->where('m.spare', (bool) $f['spare']))
            ->when($f['released'] ?? false, fn ($q) => $q->where('m.manufacture_status', 'Manufactured')->where('m.hold_status', 'R')->where('m.status', '<>', 4))
            ->orderBy('m.wo_no')->orderBy('m.serial_no')
            ->get(['m.id', 'm.wo_no', 'm.serial_no', 'm.tag_no', 'm.spare', 'm.qty', 'm.issued_qty', 'm.fg_qty', 'm.despatch_qty', 'm.fg_to_component_qty', 'm.status', 'm.hold_status', 'm.assembly_date',
                'd.ms4b as ppc_ms4b', 'd.ppc_days', 'd.shipment_days', 'd.ms6b as ppc_ms6b', 'r5.ms5c_date as ms5c_rescheduled', 'r6.ms6c_date as ms6c_rescheduled',
                'sl.lot_no', 'sl.updated_at as lot_updated_at', 'u.name as lot_updated_by', 'l.description', 'l.ship_to_code', 'l.unit_price', 'l.valve_size', 'l.rating', 'l.model', 'l.exworks_date', 'l.part_no',
                'ms.ms4b_date', 'ms.ms4bm_date', 'ms.ms4c_date', 'ms.ms5c_date', 'ms.ms6b_date', 'ms.ms6bm_date', 'ms.ms6c_date', 'ms.shipment_lot as planned_lot',
                'w.id as work_order_id', 'w.wo_date', 'w.currency_id', 'w.region_id', 'cu.company_name as customer']);

        $days = DB::table('rel_fg_ship_days')->get()->keyBy('wo_type_code');
        $add = fn (?string $date, int $n) => $date ? Carbon::parse($date)->addDays($n)->toDateString() : null;

        $rows->each(function ($r) use ($days, $add) {
            $r->ms4 = $r->ms4c_date ?? $r->ms4bm_date ?? $r->ms4b_date ?? $r->ppc_ms4b ?? $r->assembly_date;
            $r->ms5 = $r->ms5c_rescheduled ?? $r->ms5c_date ?? $add($r->ms4, (int) $r->ppc_days);
            $r->ms6b = $r->ms6bm_date ?? $r->ms6b_date ?? $r->ppc_ms6b;
            $r->ms6c = $r->ms6c_rescheduled ?? $r->ms6c_date ?? $add($r->ms5, (int) $r->shipment_days);
            $d = $days[self::typeCode($r->wo_no)] ?? null;
            $r->boa6c = $r->lot_no === null ? null : (int) ($d->fg_to_pack ?? 0) + (int) ($d->pack_to_ship ?? 0);
        });
        // Expected shipment: the latest MS-5C in the WO's lot plus the lot's FG-to-pack and pack-to-ship days.
        $latest = $rows->whereNotNull('lot_no')->groupBy(fn ($r) => $r->wo_no.'|'.$r->lot_no)->map(fn ($g) => $g->pluck('ms5')->filter()->max());
        $rows->each(fn ($r) => $r->expected = $r->lot_no === null ? null : $add($latest[$r->wo_no.'|'.$r->lot_no] ?? null, (int) $r->boa6c));

        return $rows;
    }

    /** Contract review details per work order (latest issue): partial shipment, final destination, site location, SCOMET, PED, commercial terms. */
    public function contractTerms(Collection $workOrderIds): Collection
    {
        $names = fn (string $list) => DB::table('lookup_values')->where('list', $list)->pluck('name', 'legacy_id');
        [$applicable, $country, $basis] = [$names('cr_applicable'), $names('country'), $names('price_basis')];

        return DB::table('contract_reviews')->whereIn('work_order_id', $workOrderIds->filter()->unique())->orderBy('id')->get()->keyBy('work_order_id')
            ->map(function ($cr) use ($applicable, $country, $basis) {
                $flags = json_decode((string) $cr->legal_flags, true) ?: [];

                return (object) ['id' => $cr->id, 'partial' => $applicable[$cr->partial_shipment_id] ?? null, 'destination' => $cr->final_destination, 'site' => $country[$cr->site_location_id] ?? null,
                    'scomet' => ! empty($flags['scomet']), 'ped' => ! empty($flags['ped']), 'price_basis' => $basis[$cr->price_basis_id] ?? null, 'delivery' => $basis[$cr->delivery_terms_id] ?? null,
                    'payment_terms_id' => $cr->payment_terms_id, 'legalisation_id' => $cr->legalisation_id];
            });
    }

    /** Shipment Lot list. mode new: released serials not fully despatched with no lot; modify / lot: with a lot; view: all released with MS-4C/4B. */
    public function lotSerials(int $unit, string $mode, string $wo = '', string $serial = ''): Collection
    {
        $rows = $this->serials($unit, ['wo' => $wo, 'serial' => $serial, 'released' => true])
            ->filter(fn ($r) => (float) $r->qty - (float) $r->despatch_qty > 0)
            ->filter(fn ($r) => match ($mode) {
                'new' => $r->lot_no === null,
                'modify', 'lot' => $r->lot_no !== null,
                default => $r->ms4 !== null,
            })->values();
        $terms = $this->contractTerms($rows->pluck('work_order_id'));
        $rows->each(fn ($r) => $r->cr = $terms[$r->work_order_id] ?? null);

        return $rows;
    }

    /** Work orders the Shipment Lot screen can open in the mode. @return list<string> */
    public function lotOrders(int $unit, string $mode): array
    {
        return $this->lotSerials($unit, $mode === 'modify' ? 'modify' : 'new')->pluck('wo_no')->unique()->values()->all();
    }

    /** Desktop SaveFunction: one lot number (> 0) for the chosen serials of a work order. @param list<string> $serials */
    public function saveLot(int $unit, string $wo, array $serials, mixed $lot, ?string $by, bool $new): int
    {
        if (! is_numeric($lot) || (int) $lot != $lot || (int) $lot <= 0) {
            throw ValidationException::withMessages(['lot' => 'Kindly enter valid lot number.']);
        }
        if ($serials === []) {
            throw ValidationException::withMessages(['serials' => 'Kindly select the serial numbers.']);
        }
        $allowed = $this->lotSerials($unit, $new ? 'new' : 'modify', $wo)->pluck('serial_no')->all();
        if ($bad = array_values(array_diff($serials, $allowed))) {
            throw ValidationException::withMessages(['serials' => ($new ? 'Not open for a new lot: ' : 'No lot to change: ').implode(', ', $bad)]);
        }

        return DB::transaction(function () use ($unit, $wo, $serials, $lot, $by) {
            foreach ($serials as $serial) {
                $this->upsert('rel_shipment_lots', $serial, ['unit' => $unit, 'wo_no' => $wo, 'lot_no' => (int) $lot, 'updated_by_code' => $by]);
            }

            return count($serials);
        });
    }

    /**
     * Rescheduling MS-6C: valves fully through assembly, accepted on a valve order and not despatched, released and not closed.
     * mode new: no reschedule yet; modify / view: rescheduled.
     */
    public function ms6cSerials(int $unit, string $mode, string $wo = '', string $serial = ''): Collection
    {
        $accepted = DB::table('str_issue_orders')->where('unit', $unit)->where('system_generated', true)->where('completed', '<>', IssueService::CANCELLED)
            ->groupBy('serial_no')->selectRaw('serial_no, SUM(acc_qty) as qty')->pluck('qty', 'serial_no');

        return $this->serials($unit, ['spare' => false, 'released' => true])
            ->filter(fn ($r) => (float) $r->qty > 0 && (float) $r->fg_qty >= (float) $r->qty && (float) $r->qty - (float) $r->despatch_qty > 0 && ! in_array((int) $r->status, [3, 4], true))
            ->filter(fn ($r) => (float) ($accepted[$r->serial_no] ?? 0) - (float) $r->despatch_qty > 0)
            ->filter(fn ($r) => $mode === 'new' ? $r->ms6c_rescheduled === null : $r->ms6c_rescheduled !== null)
            ->filter(fn ($r) => ($wo === '' || str_contains($r->wo_no, $wo)) && ($serial === '' || str_contains($r->serial_no, $serial)))
            ->values();
    }

    /** Desktop SaveFunction / exceltodatabase: the date cannot be in the past; an existing reschedule is updated. */
    public function rescheduleMs6c(int $unit, string $wo, string $serial, mixed $date, ?string $by): void
    {
        if (! DB::table('mrp_serials')->where('wo_no', $wo)->where('serial_no', $serial)->exists()) {
            throw ValidationException::withMessages(['serial' => "Invalid WO number / serial number: {$wo} / {$serial}."]);
        }
        $on = $this->date($date);
        if ($on === null || $on->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['date' => "Invalid MS-6C date for {$serial}: it cannot be before today."]);
        }
        $this->upsert('rel_ms6c_reschedules', $serial, ['unit' => $unit, 'wo_no' => $wo, 'ms6c_date' => $on->toDateString(), 'updated_by_code' => $by]);
    }

    /** @param list<list<mixed>> $rows WO, serial, date: all or nothing */
    public function uploadMs6c(int $unit, array $rows, ?string $by): int
    {
        return DB::transaction(function () use ($unit, $rows, $by) {
            foreach ($rows as $row) {
                [$wo, $serial, $date] = array_pad(array_values($row), 3, null);
                if (trim((string) $date) === '') {
                    throw ValidationException::withMessages(['sheet' => 'Kindly enter the date for all serial numbers.']);
                }
                $this->rescheduleMs6c($unit, trim((string) $wo), trim((string) $serial), $date, $by);
            }

            return count($rows);
        });
    }

    /** FG-to-ship days per WO type code; the codes of the WO type list are offered even before they have days. */
    public function shipDays(): Collection
    {
        $saved = DB::table('rel_fg_ship_days')->get()->keyBy('wo_type_code');
        $codes = DB::table('lookup_values')->where('list', 'wo_type')->get(['name', 'meta'])
            ->mapWithKeys(fn ($v) => [strtoupper((string) (json_decode((string) $v->meta, true)['code'] ?? '')) => $v->name])->filter(fn ($n, $c) => $c !== '');
        $serialCodes = DB::table('mrp_serials')->distinct()->pluck('wo_no')->map(fn ($wo) => self::typeCode($wo))->filter()->unique();

        return $codes->keys()->merge($serialCodes)->merge($saved->keys())->unique()->sort()->values()
            ->map(fn ($c) => (object) ['code' => $c, 'name' => $codes[$c] ?? null, 'fg_to_pack' => (int) ($saved[$c]->fg_to_pack ?? 0), 'pack_to_ship' => (int) ($saved[$c]->pack_to_ship ?? 0), 'saved' => isset($saved[$c])]);
    }

    public function saveShipDays(string $code, mixed $fgToPack, mixed $packToShip, ?string $by): void
    {
        $code = strtoupper(trim($code));
        $errors = [];
        if (! preg_match('/^[A-Z]{1,6}$/', $code)) {
            $errors['code'] = 'The WO type code is 1 to 6 letters.';
        }
        foreach (['fg_to_pack' => $fgToPack, 'pack_to_ship' => $packToShip] as $k => $v) {
            if (! is_numeric($v) || (int) $v != $v || (int) $v < 0 || (int) $v > 365) {
                $errors[$k] = 'Days must be a whole number from 0 to 365.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $this->upsert('rel_fg_ship_days', $code, ['fg_to_pack' => (int) $fgToPack, 'pack_to_ship' => (int) $packToShip, 'updated_by_code' => $by], 'wo_type_code');
    }

    /** @param array<string, mixed> $values */
    private function upsert(string $table, string $key, array $values, string $column = 'serial_no'): void
    {
        $q = DB::table($table)->where($column, $key);
        $q->exists() ? $q->update($values + ['updated_at' => now()]) : DB::table($table)->insert([$column => $key] + $values + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return is_numeric($value) ? Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay() : Carbon::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}

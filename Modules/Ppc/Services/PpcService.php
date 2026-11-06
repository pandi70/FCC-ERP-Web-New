<?php

namespace Modules\Ppc\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/** Paint Index, MS-5C rescheduling, validation plan, resources and paint instruments. */
class PpcService
{
    private function assertSerial(string $wo, string $serial, string $field = 'serial'): void
    {
        if (! DB::table('mrp_serials')->where('wo_no', $wo)->where('serial_no', $serial)->exists()) {
            throw ValidationException::withMessages([$field => "Invalid WO number / serial number: {$wo} {$serial}."]);
        }
    }

    /** Desktop Paint Index: one coating per serial and AO type. */
    public function saveIndex(string $wo, string $serial, string $type, string $coating, ?string $by, bool $replace = false): void
    {
        $this->assertSerial($wo, $serial);
        if (! DB::table('ppc_ao_types')->where('code', $type)->exists()) {
            throw ValidationException::withMessages(['type' => 'Kindly select the AO type.']);
        }
        if (! DB::table('ppc_coating_systems')->where('code', $coating)->exists()) {
            throw ValidationException::withMessages(['coating' => "Invalid coating number: {$coating}."]);
        }
        $key = ['wo_no' => $wo, 'serial_no' => $serial, 'ao_type' => $type];
        $exists = DB::table('ppc_paint_index')->where($key)->exists();
        if ($exists && ! $replace) {
            throw ValidationException::withMessages(['serial' => "Duplicate entry: {$serial}."]);
        }
        $exists ? DB::table('ppc_paint_index')->where($key)->update(['coating_code' => $coating, 'updated_by_code' => $by, 'updated_at' => now()])
            : DB::table('ppc_paint_index')->insert($key + ['coating_code' => $coating, 'updated_by_code' => $by, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Rows of an uploaded sheet below its heading, the columns given. @return list<list<mixed>> */
    public function sheetRows(string $path, int $columns): array
    {
        $rows = [];
        foreach (array_slice(IOFactory::load($path)->getActiveSheet()->toArray(null, false, false), 1) as $row) {
            if (trim((string) ($row[0] ?? '')) !== '') {
                $rows[] = array_slice(array_pad($row, $columns, null), 0, $columns);
            }
        }

        return $rows;
    }

    /** All or nothing, like the desktop upload. @param list<list<mixed>> $rows WO, serial, AO type, coating */
    public function uploadIndex(array $rows, ?string $by): int
    {
        return DB::transaction(function () use ($rows, $by) {
            foreach ($rows as [$wo, $serial, $type, $coating]) {
                $this->saveIndex(trim((string) $wo), trim((string) $serial), trim((string) $type), trim((string) $coating), $by);
            }

            return count($rows);
        });
    }

    /** Serials still to be built: kit not fully issued, not on hold-closed status, and not reversed. */
    public function reschedulable(int $unit, string $wo = '', string $serial = ''): Collection
    {
        return DB::table('mrp_serials as m')->leftJoin('ppc_ms5c_reschedules as r', fn ($j) => $j->on('r.wo_no', '=', 'm.wo_no')->on('r.serial_no', '=', 'm.serial_no'))
            ->where('m.unit', $unit)->whereRaw('m.qty - m.issued_qty > 0')->whereNotIn('m.status', [3, 4, 10])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('str_issue_orders as o')->whereColumn('o.serial_no', 'm.serial_no')->where('o.completed', 5))
            ->when($wo !== '', fn ($q) => $q->where('m.wo_no', 'like', "%{$wo}%"))->when($serial !== '', fn ($q) => $q->where('m.serial_no', 'like', "%{$serial}%"))
            ->orderBy('m.wo_no')->orderBy('m.serial_no')->get(['m.wo_no', 'm.serial_no', 'm.tag_no', 'r.ms5c_date']);
    }

    /** Desktop Rescheduling: the date cannot be in the past. */
    public function reschedule(string $wo, string $serial, string $date, ?string $by): void
    {
        $this->assertSerial($wo, $serial);
        $on = $this->date($date);
        if ($on === null || $on->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['date' => 'Kindly enter the valid date.']);
        }
        $key = ['wo_no' => $wo, 'serial_no' => $serial];
        DB::table('ppc_ms5c_reschedules')->updateOrInsert($key, ['ms5c_date' => $on->toDateString(), 'updated_by_code' => $by, 'updated_at' => now()]);
    }

    /** @param list<list<mixed>> $rows WO, serial, date */
    public function uploadReschedule(array $rows, ?string $by): int
    {
        return DB::transaction(function () use ($rows, $by) {
            foreach ($rows as [$wo, $serial, $date]) {
                $this->reschedule(trim((string) $wo), trim((string) $serial), (string) $date, $by);
            }

            return count($rows);
        });
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return is_numeric($value) ? Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay() : Carbon::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /** A validation request (the desktop raises these from Planning Output, which is not moved). */
    public function raiseValidation(array $v, ?string $by): void
    {
        $this->assertSerial($v['wo_no'], $v['serial_no'], 'request.serial_no');
        if (! DB::table('ppc_test_descriptions')->where('code', $v['test_code'])->exists()) {
            throw ValidationException::withMessages(['request.test_code' => 'Choose the test.']);
        }
        if (! DB::table('ppc_test_types')->where('code', $v['test_type'])->exists()) {
            throw ValidationException::withMessages(['request.test_type' => 'Choose the test type.']);
        }
        $key = ['wo_no' => $v['wo_no'], 'serial_no' => $v['serial_no'], 'test_type' => $v['test_type'], 'test_code' => $v['test_code']];
        if (DB::table('ppc_validations')->where($key)->exists()) {
            throw ValidationException::withMessages(['request.test_code' => 'This test is already planned for the serial.']);
        }
        DB::table('ppc_validations')->insert($key + ['temp_code' => 'VAL'.now()->format('ymdHis').random_int(10, 99), 'requested_by' => $v['requested_by'] ?: 'FCC', 'tpi_scope' => ($v['tpi_scope'] ?? '') ?: null, 'created_by_code' => $by, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Desktop: a test plan date cannot be in the past. */
    public function planValidation(int $id, string $date, ?string $by): void
    {
        $on = $date === '' ? null : Carbon::parse($date)->startOfDay();
        if ($on === null || $on->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['plan' => 'Kindly select the valid date.']);
        }
        DB::table('ppc_validations')->where('id', $id)->update(['plan_date' => $on->toDateString(), 'modified_by_code' => $by, 'updated_at' => now()]);
    }

    /** Closing a test with its report. A serial given as reference must exist. */
    public function reportValidation(int $id, string $reportNo, string $referSerial, ?string $by): void
    {
        if (trim($reportNo) === '') {
            throw ValidationException::withMessages(['report' => 'Report number should not be empty.']);
        }
        if ($referSerial !== '' && ! DB::table('mrp_serials')->where('serial_no', $referSerial)->exists()) {
            throw ValidationException::withMessages(['report' => 'Kindly enter the valid serial number.']);
        }
        DB::table('ppc_validations')->where('id', $id)->update(['report_no' => trim($reportNo), 'refer_serial' => $referSerial ?: null, 'modified_by_code' => $by, 'updated_at' => now()]);
    }

    /** Desktop Manufacturing Resource Plan: production resources, one row per part. */
    public function saveResource(array $r, ?string $by): void
    {
        if (! DB::table('bom_part_numbers')->where('part_number', $r['part_number'])->exists()) {
            throw ValidationException::withMessages(['form.part_number' => 'Kindly select the part number.']);
        }
        foreach (['next_assess_on' => 'Next assessment date', 'replace_on' => 'Expected replacement date'] as $field => $label) {
            if (Carbon::parse($r[$field])->isSameDay(now())) {
                throw ValidationException::withMessages(["form.{$field}" => "{$label} should not be today's date."]);
            }
        }
        DB::table('ppc_resources')->updateOrInsert(['part_number' => $r['part_number']], ['group_code' => $r['group_code'], 'sub_group_code' => $r['sub_group_code'], 'capability' => trim($r['capability']), 'calib_status' => $r['calib_status'],
            'next_assess_on' => $r['next_assess_on'], 'replace_on' => $r['replace_on'], 'avail_qty' => (int) $r['avail_qty'], 'max_flag' => (bool) $r['max_flag'], 'active' => (bool) $r['active'], 'updated_by_code' => $by, 'updated_at' => now()]);
    }

    /**
     * Desktop Paint Instrument Details: one plan a month, and a change makes a new revision of its number.
     *
     * @param  list<array<string, string>>  $lines  inst_type, equipment, calibrated_on, due_on
     */
    public function saveInstruments(?int $id, string $date, array $lines, ?string $by): string
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add the instruments.']);
        }
        foreach ($lines as $i => $l) {
            if (($l['inst_type'] ?? '') === '') {
                throw ValidationException::withMessages(["lines.{$i}.inst_type" => 'Kindly select the instrument type.']);
            }
            if (trim($l['equipment'] ?? '') === '' || ($l['calibrated_on'] ?? '') === '' || ($l['due_on'] ?? '') === '') {
                throw ValidationException::withMessages(["lines.{$i}.equipment" => 'Kindly select the valid date and instrument code.']);
            }
        }
        $on = Carbon::parse($date);

        return DB::transaction(function () use ($id, $on, $lines, $by) {
            if ($id === null) {
                $sameMonth = DB::table('ppc_paint_instruments')->whereBetween('pi_date', [$on->copy()->startOfMonth()->toDateString(), $on->copy()->endOfMonth()->toDateString()])->exists();
                if ($sameMonth) {
                    throw ValidationException::withMessages(['date' => 'Plan already available for this month.']);
                }
                $used = DB::table('ppc_paint_instruments')->pluck('pi_no')->map(fn ($n) => (int) substr($n, 6, 4))->max() ?? 0;
                $no = 'PI'.$on->format('ym').sprintf('%04d', $used + 1);
                $id = DB::table('ppc_paint_instruments')->insertGetId(['pi_no' => $no, 'pi_date' => $on->toDateString(), 'updated_by_code' => $by, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                $current = (string) DB::table('ppc_paint_instruments')->where('id', $id)->value('pi_no');
                [$base, $rev] = array_pad(explode('-', $current), 2, '0');
                $no = sprintf('%s-%02d', $base, (int) $rev + 1);
                DB::table('ppc_paint_instruments')->where('id', $id)->update(['pi_no' => $no, 'updated_by_code' => $by, 'updated_at' => now()]);
                DB::table('ppc_paint_instrument_lines')->where('plan_id', $id)->delete();
            }
            foreach ($lines as $l) {
                DB::table('ppc_paint_instrument_lines')->insert(['plan_id' => $id, 'inst_type' => $l['inst_type'], 'equipment' => trim($l['equipment']), 'calibrated_on' => $l['calibrated_on'], 'due_on' => $l['due_on']]);
            }

            return $no;
        });
    }
}

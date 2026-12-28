<?php

namespace Modules\Assembly\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** TPI schedule (desktop TPISchedule): per work order whether TPI applies, per serial the stage dates and status. */
class TpiService
{
    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }

    /** Serials of a work order with their schedule. */
    public function serials(int $unit, string $wo): Collection
    {
        return DB::table('mrp_serials as s')->leftJoin('asm_tpi_serials as t', 't.serial_no', '=', 's.serial_no')
            ->where('s.unit', $unit)->where('s.wo_no', $wo)->orderBy('s.serial_no')
            ->get(['s.serial_no', 's.tag_no', 's.status as serial_status', 't.status', 't.stages', 't.sales_confirmed', 't.fail_reason', 't.remarks']);
    }

    /** Work orders with a schedule, newest first, for the list. */
    public function orders(int $unit, string $term = ''): Collection
    {
        return DB::table('asm_tpi_orders as o')->whereExists(fn ($q) => $q->select(DB::raw(1))->from('mrp_serials as s')->whereColumn('s.wo_no', 'o.wo_no')->where('s.unit', $unit))
            ->when($term !== '', fn ($q) => $q->where('o.wo_no', 'like', "%{$term}%"))->orderByDesc('o.updated_at')->limit(100)
            ->get(['o.*', DB::raw("(SELECT COUNT(*) FROM asm_tpi_serials t WHERE t.wo_no = o.wo_no AND t.status IN ('Completed','Cancelled')) as done"), DB::raw('(SELECT COUNT(*) FROM asm_tpi_serials t WHERE t.wo_no = o.wo_no) as scheduled')]);
    }

    public function saveOrder(int $unit, string $wo, bool $applicable, ?string $agency, ?string $remarks, User $by): void
    {
        if (! DB::table('mrp_serials')->where('unit', $unit)->where('wo_no', $wo)->exists()) {
            throw ValidationException::withMessages(['wo' => 'Invalid work order number.']);
        }
        DB::table('asm_tpi_orders')->updateOrInsert(['wo_no' => $wo], ['applicable' => $applicable, 'agency' => mb_substr(trim((string) $agency), 0, 100) ?: null,
            'remarks' => mb_substr(trim((string) $remarks), 0, 300) ?: null, 'updated_by_code' => $this->code($by), 'updated_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $d  status, stages => [stage => [planned, done]], sales_confirmed, fail_reason, remarks
     */
    public function saveSerial(int $unit, string $wo, string $serial, array $d, User $by): void
    {
        if (! DB::table('mrp_serials')->where('unit', $unit)->where('wo_no', $wo)->where('serial_no', $serial)->exists()) {
            throw ValidationException::withMessages(['serial' => 'Invalid serial number for this work order.']);
        }
        if (! DB::table('asm_tpi_orders')->where('wo_no', $wo)->exists()) {
            throw ValidationException::withMessages(['serial' => 'Save the work order TPI details first.']);
        }
        $status = (string) ($d['status'] ?? 'Scheduled');
        if (! in_array($status, config('fcc_assembly.tpi_statuses'), true)) {
            throw ValidationException::withMessages(['status' => 'Choose the status.']);
        }
        $stages = [];
        foreach (array_keys(config('fcc_assembly.tpi_stages')) as $key) {
            [$planned, $done] = [$this->date($d['stages'][$key]['planned'] ?? null, "stages.{$key}.planned"), $this->date($d['stages'][$key]['done'] ?? null, "stages.{$key}.done")];
            if ($done !== null && $done->gt(now()->endOfDay())) {
                throw ValidationException::withMessages(["stages.{$key}.done" => 'Completed date is later than today.']);
            }
            if ($planned !== null || $done !== null) {
                $stages[$key] = ['planned' => $planned?->toDateString(), 'done' => $done?->toDateString()];
            }
        }
        if ($status === 'Completed') {
            $open = collect($stages)->filter(fn ($s) => $s['planned'] !== null && $s['done'] === null)->keys()->map(fn ($k) => config('fcc_assembly.tpi_stages')[$k]);
            if ($open->isNotEmpty()) {
                throw ValidationException::withMessages(['status' => 'Stages not completed: '.$open->implode(', ').'.']);
            }
        }
        $reason = mb_substr(trim((string) ($d['fail_reason'] ?? '')), 0, 200);
        if ($status === 'Failed' && $reason === '') {
            throw ValidationException::withMessages(['fail_reason' => 'Kindly enter the failure reason.']);
        }
        DB::table('asm_tpi_serials')->updateOrInsert(['serial_no' => $serial], ['wo_no' => $wo, 'status' => $status, 'stages' => json_encode($stages), 'sales_confirmed' => (bool) ($d['sales_confirmed'] ?? false),
            'fail_reason' => $reason ?: null, 'remarks' => mb_substr(trim((string) ($d['remarks'] ?? '')), 0, 300) ?: null, 'updated_by_code' => $this->code($by), 'updated_at' => now()]);
    }

    private function date(mixed $value, string $field): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'Kindly enter a valid date.']);
        }
    }
}

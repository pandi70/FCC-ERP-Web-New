<?php

namespace Modules\Ppc\Services;

use App\Support\UnitContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** PPC Reports (desktop Reports: MS-5C, Manufacturing Capability Status). Seat Leak and Name Plate have no query in the desktop. */
class PpcReportService
{
    /** key => [label, group, filters used, description, state choices] */
    public const REPORTS = [
        'ms5c' => ['MS-5C report', 'Schedule', ['wo', 'serial', 'month'], 'Valves by MS-4C date, with lead days, the MS-5C date and week, and kit progress.'],
        'ms5c_weeks' => ['MS-5C by week', 'Schedule', ['month'], 'Valve quantity due in each week of each MS-4C month.'],
        'capability' => ['Manufacturing capability status', 'Resources', ['state'], 'Production resources with capability, calibration and assessment dates.', ['max' => 'Maximum capability only']],
    ];

    /** @return array<string, array<int, mixed>> */
    public function reports(): array
    {
        return self::REPORTS;
    }

    /** @return array<string, string> */
    public function months(): array
    {
        return $this->schedule([])->pluck('ms4')->filter()->map(fn ($d) => Carbon::parse($d)->startOfMonth())->unique()->sortDesc()->mapWithKeys(fn ($m) => [$m->toDateString() => $m->format('M Y')])->all();
    }

    /**
     * @param  array<string, mixed>  $f  filters: wo, serial, month, state
     * @return array{columns: array<string, string>, rows: Collection, totals: array<string, float>, money: list<string>}
     */
    public function run(string $report, array $f): array
    {
        return match ($report) {
            'ms5c' => $this->ms5c($f),
            'ms5c_weeks' => $this->weeks($f),
            'capability' => $this->capability($f),
        };
    }

    /** SQL Server DATEPART(wk): week 1 holds 1 January and weeks start on Sunday. */
    public function week(Carbon $date): int
    {
        return intdiv($date->dayOfYear - 1 + $date->copy()->startOfYear()->dayOfWeek, 7) + 1;
    }

    /** Valves to build, with MS-4C from the web schedule or the old one. */
    private function schedule(array $f): Collection
    {
        $unit = app(UnitContext::class)->id();
        $web = DB::table('manufacturing_schedule_lines as s')->join('work_order_lines as l', 'l.id', '=', 's.work_order_line_id')->whereNotNull('l.serial_no')->get(['l.serial_no', 's.ms4b_date', 's.ms4c_date', 's.ms5c_date'])->keyBy('serial_no');
        $done = DB::table('str_issue_orders')->where('unit', $unit)->where('system_generated', true)->whereIn('completed', [1, 2])->groupBy('serial_no')->selectRaw('serial_no, SUM(comp_qty) as qty')->pluck('qty', 'serial_no');

        return DB::table('mrp_serials as m')->leftJoin('ppc_schedule_dates as d', 'd.serial_no', '=', 'm.serial_no')->leftJoin('ppc_ms5c_reschedules as r', fn ($j) => $j->on('r.serial_no', '=', 'm.serial_no')->on('r.wo_no', '=', 'm.wo_no'))
            ->where('m.unit', $unit)->where('m.spare', false)->whereNotIn('m.status', [3, 4])->where('m.manufacture_status', 'Manufactured')
            ->when(($f['wo'] ?? '') !== '', fn ($q) => $q->where('m.wo_no', 'like', '%'.$f['wo'].'%'))->when(($f['serial'] ?? '') !== '', fn ($q) => $q->where('m.serial_no', 'like', '%'.$f['serial'].'%'))
            ->orderBy('m.wo_no')->orderBy('m.serial_no')->get(['m.wo_no', 'm.serial_no', 'm.qty', 'm.issued_qty', 'm.assembly_date', 'd.ms4b', 'd.hydro_days', 'd.accessory_days', 'd.assembly_days', 'd.ppc_days', 'r.ms5c_date as rescheduled'])
            ->map(function ($s) use ($web, $done) {
                $w = $web[$s->serial_no] ?? null;
                $s->ms4 = $w->ms4c_date ?? $w->ms4b_date ?? $s->ms4b ?? $s->assembly_date;
                $s->ms5 = $w->ms5c_date ?? ($s->ms4 ? Carbon::parse($s->ms4)->addDays((int) $s->ppc_days)->toDateString() : null);
                $s->done = (float) ($done[$s->serial_no] ?? 0);

                return $s;
            })->filter(fn ($s) => $s->ms4 !== null)->values();
    }

    private function inMonth(Collection $rows, array $f): Collection
    {
        if (($f['month'] ?? '') === '') {
            return $rows;
        }
        $month = Carbon::parse($f['month']);

        return $rows->filter(fn ($s) => Carbon::parse($s->ms4)->isSameMonth($month));
    }

    private function ms5c(array $f): array
    {
        $rows = $this->inMonth($this->schedule($f), $f)->sortBy('ms4')->map(fn ($s) => ['wo' => $s->wo_no, 'serial' => $s->serial_no, 'ms4c' => $this->date($s->ms4), 'qty' => (float) $s->qty, 'hydro' => (int) $s->hydro_days, 'accessory' => (int) $s->accessory_days, 'assembly' => (int) $s->assembly_days,
            'total' => (int) $s->ppc_days, 'ms5c' => $this->date($s->ms5), 'week' => $s->ms5 ? $this->week(Carbon::parse($s->ms5)) : null, 'rescheduled' => $this->date($s->rescheduled), 'issued' => (float) $s->issued_qty, 'completed' => $s->done]);

        return $this->result(['wo' => 'WO number', 'serial' => 'Serial number', 'ms4c' => 'MS-4C', 'qty' => 'MS-5C qty', 'hydro' => 'Hydro lead days', 'accessory' => 'Acc & tubing', 'assembly' => 'VA lead days', 'total' => 'Total lead days', 'ms5c' => 'MS-5C', 'week' => 'MS-5C week', 'rescheduled' => 'Rescheduled to', 'issued' => 'Kit issued qty', 'completed' => 'Completed qty'], $rows, ['qty', 'issued', 'completed']);
    }

    private function weeks(array $f): array
    {
        $rows = $this->inMonth($this->schedule($f), $f)->filter(fn ($s) => $s->ms5 !== null)
            ->groupBy(fn ($s) => Carbon::parse($s->ms4)->format('Y-m').'|'.$this->week(Carbon::parse($s->ms5)))->map(fn ($g, $key) => [
                'sort' => $key, 'month' => Carbon::parse($g->first()->ms4)->format('M Y'), 'week' => (int) explode('|', $key)[1], 'qty' => (float) $g->sum('qty'), 'serials' => $g->count(),
            ])->sortBy([['month', 'asc'], ['week', 'asc']])->sortBy('sort');

        return $this->result(['month' => 'MS-4C month', 'week' => 'MS-5C week', 'serials' => 'Serials', 'qty' => 'Quantity'], $rows, ['serials', 'qty']);
    }

    private function capability(array $f): array
    {
        $rows = DB::table('ppc_resources as r')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'r.part_number')->leftJoin('ppc_res_groups as g', 'g.code', '=', 'r.group_code')
            ->leftJoin('ppc_res_sub_groups as s', fn ($j) => $j->on('s.code', '=', 'r.sub_group_code')->on('s.group_code', '=', 'r.group_code'))->leftJoin('ppc_calib_statuses as c', 'c.code', '=', 'r.calib_status')
            ->when(($f['state'] ?? '') === 'max', fn ($q) => $q->where('r.max_flag', true))->orderBy('r.part_number')
            ->get(['r.*', 'p.description', 'g.description as group_name', 's.description as sub_group', 'c.description as calibration'])
            ->map(fn ($r) => ['part' => $r->part_number, 'description' => $r->description, 'qty' => (int) $r->avail_qty, 'group' => $r->group_name, 'sub_group' => $r->sub_group, 'capability' => $r->capability, 'calibration' => $r->calibration,
                'next' => $this->date($r->next_assess_on), 'replace' => $this->date($r->replace_on), 'max' => $r->max_flag ? 'Max' : '-', 'status' => $r->active ? 'Active' : 'In-active']);

        return $this->result(['part' => 'Part number', 'description' => 'Description', 'qty' => 'Available qty', 'group' => 'Resource group', 'sub_group' => 'Resource sub-group', 'capability' => 'Capability', 'calibration' => 'Calibration status', 'next' => 'Next assessment', 'replace' => 'Expected replacement', 'max' => 'Maxi', 'status' => 'Status'], $rows, ['qty']);
    }

    private function result(array $columns, Collection $rows, array $sum): array
    {
        $totals = [];
        foreach ($sum as $col) {
            $totals[$col] = round($rows->sum(fn ($r) => (float) ($r[$col] ?? 0)), 2);
        }

        return ['columns' => $columns, 'rows' => $rows->values(), 'totals' => $totals, 'money' => []];
    }

    private function date(?string $value): string
    {
        return $value ? Carbon::parse($value)->format('d-m-Y') : '';
    }
}

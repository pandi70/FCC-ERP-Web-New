<?php

namespace Modules\Release\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Assembly\Services\ReportService as AssemblyReports;
use Modules\Stores\Services\IssueService;

/** Product Release reports (desktop Reports: MS-6C report, Shipment schedule; 25.Productionnew OTD). */
class ReleaseReportService
{
    /** key => [label, uses the date range, options] */
    public const REPORTS = [
        'ms6c' => ['MS-6C report (detailed)', false, []],
        'ms6c_weeks' => ['MS-6C report (consolidated)', false, []],
        'schedule' => ['Shipment schedule', true, []],
        'otd' => ['OTD (invoices against MS-6B)', true, []],
    ];

    public function __construct(private ReleaseService $release, private AssemblyReports $assembly) {}

    /** SQL Server DATEPART(wk): week 1 holds 1 January and weeks start on Sunday. */
    public static function week(Carbon $date): int
    {
        return intdiv($date->dayOfYear - 1 + $date->copy()->startOfYear()->dayOfWeek, 7) + 1;
    }

    /**
     * Shipped quantity lines from the imported old invoices: an EXP invoice counts once its ARE number is given, on the shipment
     * date; SUP invoices never count; every other invoice counts on the invoice date. Quantity is net of sales returns.
     *
     * @return Collection<string, Collection<int, object>> serial => [on, qty, invoice_no, invoice_date]
     */
    public function shipments(int $unit): Collection
    {
        return DB::table('rel_despatches')->where('unit', $unit)->whereNotNull('serial_no')->get()
            ->map(function ($d) {
                $prefix = strtoupper(substr((string) $d->invoice_no, 0, 3));
                $on = match (true) {
                    $prefix === 'SUP' => false,
                    $prefix === 'EXP' => trim((string) $d->are_no) === '' ? false : ($d->shipment_date ?? $d->invoice_date),
                    default => $d->invoice_date,
                };

                return $on === false ? null : (object) ['serial_no' => $d->serial_no, 'on' => $on, 'qty' => (float) $d->qty - (float) $d->returned_qty, 'invoice_no' => $d->invoice_no, 'invoice_date' => $d->invoice_date];
            })->filter(fn ($s) => $s !== null && $s->qty > 0)->groupBy('serial_no');
    }

    /** @param array<string, string> $f from, to, serial */
    public function run(string $report, int $unit, array $f): Collection
    {
        return match ($report) {
            'ms6c' => $this->ms6c($unit, $f),
            'ms6c_weeks' => $this->ms6cWeeks($unit),
            'schedule' => $this->schedule($unit, $f),
            'otd' => $this->otd($unit, $f),
            default => abort(404),
        };
    }

    /**
     * MS-6C report, detailed: open valves (manufactured, not closed / cancelled, with an MS-4C/4B) whose valve FG date is empty or
     * in this month; MS-6C quantity = quantity less what shipped before the 1st of this month.
     */
    public function ms6c(int $unit, array $f = []): Collection
    {
        $first = now()->startOfMonth()->toDateString();
        $ships = $this->shipments($unit);
        $fg = DB::table('asm_aans as a')->join('str_issue_orders as o', 'o.iss_no', '=', 'a.iss_no')->where('a.unit', $unit)->where('o.system_generated', true)
            ->where('o.completed', '<>', IssueService::CANCELLED)->whereNotNull('a.final_on')->where('a.qty_acc', '>', 0)->groupBy('a.serial_no')->selectRaw('a.serial_no, MAX(a.final_on) as on_date')->pluck('on_date', 'serial_no');
        $orders = DB::table('str_issue_orders')->where('unit', $unit)->where('system_generated', true)->whereIn('completed', [1, 2])->groupBy('serial_no')
            ->selectRaw('serial_no, SUM(ord_qty) as ord, SUM(comp_qty) as comp, SUM(ret_qty) as ret')->get()->keyBy('serial_no');

        return $this->release->serials($unit, ['spare' => false, 'serial' => $f['serial'] ?? ''])
            ->filter(fn ($r) => ! in_array((int) $r->status, [3, 4], true) && $r->ms4 !== null)
            ->filter(fn ($r) => ($fg[$r->serial_no] ?? null) === null || $fg[$r->serial_no] >= $first)
            ->map(function ($r) use ($ships, $first, $orders) {
                $s = $ships->get($r->serial_no, collect());
                $before = (float) $s->filter(fn ($x) => $x->on < $first)->sum('qty');
                $after = (float) $s->filter(fn ($x) => $x->on >= $first)->sum('qty');
                $qty = (float) $r->qty - $before;
                $o = $orders[$r->serial_no] ?? null;
                $done = $o ? ((float) $o->comp - (float) $o->ret >= (float) $o->ord ? (float) $o->ord : (float) $o->comp) : 0.0;

                return ['WO number' => $r->wo_no, 'Serial number' => $r->serial_no, 'MS-5C' => $r->ms5, 'MS-5C week' => $r->ms5 ? self::week(Carbon::parse($r->ms5)) : null,
                    'MS-6C quantity' => $qty, 'MS-6C' => $r->ms6c, 'MS-6C week' => $qty > 0 && $r->ms6c ? self::week(Carbon::parse($r->ms6c)) : 0,
                    'Issued quantity' => (float) $r->issued_qty, 'Completed quantity' => $done, 'Shipped before the 1st of this month' => $before, 'Shipped from the 1st of this month' => $after];
            })->sortBy([['MS-5C', 'asc'], ['WO number', 'asc']])->values();
    }

    /** MS-6C report, consolidated: per MS-5C week, the MS-6C quantity spread over the MS-6C weeks. */
    public function ms6cWeeks(int $unit): Collection
    {
        $key = fn (?string $date, ?int $week) => $date ? Carbon::parse($date)->format('Y').'-W'.str_pad((string) $week, 2, '0', STR_PAD_LEFT) : null;
        $rows = $this->ms6c($unit)->filter(fn ($r) => $r['MS-5C'] !== null)
            ->map(fn ($r) => $r + ['_6c' => $r['MS-6C week'] ? $key($r['MS-6C'], $r['MS-6C week']) : null]);
        $weeks = $rows->pluck('_6c')->filter()->unique()->sort()->values();

        return $rows->groupBy(fn ($r) => $key($r['MS-5C'], $r['MS-5C week']))->sortKeys()
            ->map(function ($g, $week) use ($weeks) {
                $row = ['MS-5C week' => $week, 'MS-6C quantity' => (float) $g->sum('MS-6C quantity')];
                foreach ($weeks as $w) {
                    $row["MS-6C {$w}"] = (float) $g->where('_6c', $w)->sum('MS-6C quantity');
                }

                return $row;
            })->values();
    }

    /** Shipment schedule: serials not fully despatched (not cancelled) with MS-4C/4B in the period, and where each stands. */
    public function schedule(int $unit, array $f): Collection
    {
        [$from, $to] = [$f['from'] ?? now()->startOfMonth()->toDateString(), $f['to'] ?? now()->toDateString()];
        $rows = $this->release->serials($unit)
            ->filter(fn ($r) => (int) $r->status !== 4 && (float) $r->qty - (float) $r->despatch_qty > 0 && $r->ms4 !== null && $r->ms4 >= $from && $r->ms4 <= $to)
            ->filter(fn ($r) => ($f['serial'] ?? '') === '' || str_contains($r->serial_no, $f['serial']))->values();
        if ($rows->isEmpty()) {
            return collect();
        }
        $terms = $this->release->contractTerms($rows->pluck('work_order_id'));
        $lookup = fn (string $list) => DB::table('lookup_values')->where('list', $list)->get(['legacy_id', 'name', 'meta'])->keyBy('legacy_id');
        [$regions, $currency, $milestones, $legal, $payTerms] = [$lookup('sales_region'), $lookup('currency'), $lookup('milestone_payment'), $lookup('croe_legalisation'), $lookup('payment_terms')];
        $mp = DB::table('contract_review_milestones')->whereIn('contract_review_id', $terms->pluck('id'))->orderBy('id')->get()->groupBy('contract_review_id');
        $counts = DB::table('mrp_serials')->whereIn('wo_no', $rows->pluck('wo_no')->unique())->where('status', '<>', 4)->groupBy('wo_no')
            ->selectRaw('wo_no, COUNT(*) as items, SUM(CASE WHEN spare THEN 0 ELSE 1 END) as valves, SUM(CASE WHEN spare THEN 1 ELSE 0 END) as spares')->get()->keyBy('wo_no');
        $orders = DB::table('str_issue_orders')->where('unit', $unit)->where('system_generated', true)->whereNotIn('completed', [2, IssueService::CANCELLED])
            ->whereIn('serial_no', $rows->pluck('serial_no'))->orderByDesc('iss_no')->get()->unique('serial_no')->keyBy('serial_no');
        $aans = DB::table('asm_aans as a')->join('str_issue_orders as o', 'o.iss_no', '=', 'a.iss_no')->where('o.system_generated', true)->whereIn('a.serial_no', $rows->pluck('serial_no'))
            ->groupBy('a.serial_no')->selectRaw('a.serial_no, MAX(a.final_on) as fg, SUM(CASE WHEN a.final_on IS NOT NULL THEN a.qty_acc ELSE 0 END) as fg_qty')->get()->keyBy('serial_no');
        $receipts = DB::table('asm_wip_details')->whereIn('serial_no', $rows->pluck('serial_no'))->where('receipt', true)->pluck('receipt_on', 'serial_no');
        $tpi = DB::table('asm_tpi_serials')->whereIn('serial_no', $rows->pluck('serial_no'))->pluck('stages', 'serial_no');
        $ships = $this->shipments($unit);

        return $rows->map(function ($r) use ($terms, $regions, $currency, $milestones, $legal, $payTerms, $mp, $counts, $orders, $aans, $receipts, $tpi, $ships) {
            $cr = $terms[$r->work_order_id] ?? null;
            $c = $counts[$r->wo_no] ?? null;
            $o = $orders[$r->serial_no] ?? null;
            $a = $aans[$r->serial_no] ?? null;
            $invoice = $ships->get($r->serial_no, collect())->max('invoice_date');
            $rate = (float) (json_decode((string) ($currency[$r->currency_id]->meta ?? ''), true)['sales_rate'] ?? 0);
            $value = ((float) $r->qty - (float) $r->despatch_qty - (float) $r->fg_to_component_qty) * (float) $r->unit_price * ($rate ?: 1);
            $stage = match (true) {
                $invoice !== null => 'm. Pending shipment',
                $a !== null && (float) $a->fg_qty > 0 => 'k. Finished stock',
                default => $r->spare ? '' : $this->assembly->stage($r->serial_no),
            };
            $row = ['Work order number' => $r->wo_no, 'Serial number' => $r->serial_no, 'V/S' => ($c && $c->valves > 0 ? 'V' : '').($c && $c->spares > 0 ? 'S' : ''), 'Items in work order' => $c ? (int) $c->items : null,
                'Region' => $regions[$r->region_id]->name ?? null, 'Customer' => $r->customer, 'Final destination' => $cr->destination ?? null, 'Payment terms' => $payTerms[$cr->payment_terms_id ?? null]->name ?? null];
            $list = $cr ? $mp->get($cr->id, collect())->values() : collect();
            foreach (range(1, 5) as $i) {
                $m = $list[$i - 1] ?? null;
                $row["MP{$i}"] = $m ? trim(($milestones[$m->milestone_id]->name ?? '').' '.rtrim(rtrim((string) $m->percent, '0'), '.').'%') : null;
            }

            return $row + ['Price basis' => $cr->price_basis ?? null, 'Delivery basis' => $cr->delivery ?? null, 'SCOMET' => $cr ? ($cr->scomet ? 'Yes' : 'No') : null,
                'Legalisation' => $legal[$cr->legalisation_id ?? null]->name ?? null, 'PED' => $cr ? ($cr->ped ? 'Yes' : 'No') : null, 'MS-4B' => $r->ms4bm_date ?? $r->ms4b_date ?? $r->ppc_ms4b ?? $r->assembly_date,
                'MS-4C' => $r->ms4c_date, 'Issued status' => $o ? match ((int) $o->status) {
                    1 => 'Completed', 2 => 'Partially issued', default => 'Not issued'
                } : null,
                'Hold status' => match ($r->hold_status) {
                    'E' => 'Engineering hold', 'P' => 'Production hold', default => (int) $r->status === 3 ? 'Closed' : ''
                },
                'MS-5C' => $r->ms5, 'MS-6C' => $r->ms6c, 'Value in INR' => round($value, 2), 'Value in INR (crores)' => round($value / 10000000, 4), 'FG date' => $a->fg ?? null, 'Invoice date' => $invoice,
                'Kit receipt' => $receipts[$r->serial_no] ?? null, 'Assembly status' => $stage, 'TPI date' => collect(json_decode((string) ($tpi[$r->serial_no] ?? null), true) ?: [])->filter(fn ($st) => ($st['done'] ?? null) === null)->pluck('planned')->filter()->min(), 'MS-6B' => $r->ms6b,
                'Sales ex-works' => $r->exworks_date, 'Tag number' => $r->spare ? $r->part_no : $r->tag_no, 'Description' => $r->description, 'Valve size' => $r->valve_size, 'Rating' => $r->rating, 'Series' => $r->model];
        });
    }

    /** OTD (25.Productionnew FormOTD): invoices in the period (at most 366 days) with the WO date and MS-6B. */
    public function otd(int $unit, array $f): Collection
    {
        [$from, $to] = [$f['from'] ?? now()->startOfMonth()->toDateString(), $f['to'] ?? now()->toDateString()];
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 366) {
            throw ValidationException::withMessages(['to' => 'Kindly choose a period of up to 366 days.']);
        }
        $lines = DB::table('rel_despatches')->where('unit', $unit)->whereBetween('invoice_date', [$from, $to])->whereNotNull('serial_no')->orderBy('invoice_date')->orderBy('invoice_no')->get();
        if ($lines->isEmpty()) {
            return collect();
        }
        $serials = $this->release->serials($unit, ['serials' => $lines->pluck('serial_no')->unique()->values()->all()])->keyBy('serial_no');

        return $lines->map(function ($d) use ($serials) {
            $s = $serials[$d->serial_no] ?? null;
            $late = $s && $s->ms6b ? (int) Carbon::parse($s->ms6b)->diffInDays(Carbon::parse($d->invoice_date), false) : null;

            return ['Work order number' => $d->wo_no, 'Serial number' => $d->serial_no, 'Invoice number' => $d->invoice_no, 'Work order date' => $s->wo_date ?? null, 'Invoice date' => $d->invoice_date,
                'Invoice quantity' => (float) $d->qty - (float) $d->returned_qty, 'MS-6B' => $s->ms6b ?? null, 'Customer' => $s->customer ?? null,
                'On time' => $late === null ? '' : ($late <= 0 ? 'Yes' : 'No'), 'Days late' => $late !== null && $late > 0 ? $late : null];
        });
    }
}

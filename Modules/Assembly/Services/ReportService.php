<?php

namespace Modules\Assembly\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Stores\Services\IssueService;

/**
 * Assembly reports (plan step 2b): Assembly WIP (desktop Assy_Wip_Rpt), Actuator list and Spare part number (C# Production
 * reports), Sub assembly serial numbers (desktop Actuatorserialnumrep), and from step 2c Assembly order status (assyrep), Assembly
 * return note reasons and Return note - reissue - no. Each is a list on screen and a CSV download.
 */
class ReportService
{
    public function __construct(private FloorService $floor, private AanService $aans) {}

    /** @return array<string, string> report key => title */
    public static function reports(): array
    {
        return ['wip' => 'Assembly WIP', 'actuators' => 'Actuator list', 'spares' => 'Spare part numbers', 'subassembly' => 'Sub assembly serial numbers',
            'orders' => 'Assembly order status', 'return_reasons' => 'Assembly return note reasons', 'return_lines' => 'Return note - reissue - no'];
    }

    /** MS-4B as planned: kit issue date by lot, else the reverse-planned date, else the serial's assembly date. */
    private function schedule(): \Closure
    {
        return fn ($q) => $q->leftJoin('work_order_lines as l', 'l.serial_no', '=', 's.serial_no')
            ->leftJoin('manufacturing_schedule_lines as ms', 'ms.work_order_line_id', '=', 'l.id')
            ->leftJoin('work_orders as w', 'w.wo_no', '=', 's.wo_no')->leftJoin('customers as cu', 'cu.id', '=', 'w.customer_id');
    }

    /**
     * Open valve serials with MS-4B in the period and where each stands (desktop "Assembly status", a. to j.).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function wip(int $unit, string $from, string $to): Collection
    {
        $ms4b = 'COALESCE(ms.ms4bm_date, ms.ms4b_date, s.assembly_date)';
        $rows = DB::table('mrp_serials as s')->tap($this->schedule())
            ->leftJoin('asm_wip_details as wd', 'wd.serial_no', '=', 's.serial_no')->leftJoin('asm_running_cards as rc', 'rc.serial_no', '=', 's.serial_no')
            ->leftJoin('asm_tpi_orders as tp', 'tp.wo_no', '=', 's.wo_no')
            ->where('s.unit', $unit)->where('s.spare', false)->whereNotIn('s.status', [3, 4, 10])->whereRaw('s.qty - s.fg_qty > 0')
            ->where(fn ($q) => $q->whereNull('s.hold_status')->orWhere('s.hold_status', 'R'))
            ->whereRaw("{$ms4b} BETWEEN ? AND ?", [$from, $to])
            ->orderBy('s.wo_no')->orderBy('s.serial_no')
            ->get(['s.wo_no', 's.serial_no', 's.tag_no', 'cu.company_name', 'l.description', 'l.valve_size', 'l.rating', 'l.model', 'l.exworks_date', DB::raw("{$ms4b} as ms4b"),
                'ms.ms4c_date', 'ms.ms5c_date', 'wd.receipt', 'wd.receipt_on', 'wd.technician_by', 'wd.act_paint_na', 'wd.act_paint_on', 'wd.valve_paint_na', 'wd.valve_paint_by', 'wd.valve_paint_on',
                'rc.data', 'rc.valve_calibration_on', 'tp.applicable as tpi_applicable']);

        return $rows->map(function ($r) {
            $aan = $this->lastValveAan($r->serial_no);
            $status = $this->ladder($r, $aan);
            $lead = $r->receipt && $r->receipt_on ? (int) Carbon::parse($r->receipt_on)->startOfDay()->diffInDays(now()->startOfDay()) : null;
            $bucket = $lead === null ? '' : collect(config('fcc_assembly.lead_buckets'))->first(fn ($label, $max) => $lead <= $max);

            return [
                'WO number' => $r->wo_no, 'Serial number' => $r->serial_no, 'Tag number' => $r->tag_no, 'Customer' => $r->company_name, 'Description' => $r->description,
                'Size' => $r->valve_size, 'Rating' => $r->rating, 'Series' => $r->model, 'MS-4B' => $r->ms4b, 'MS-4C' => $r->ms4c_date, 'MS-5C' => $r->ms5c_date,
                'Sales ex-works' => $r->exworks_date, 'Assembly status' => $status, 'TPI applicable' => $r->tpi_applicable === null ? '' : ($r->tpi_applicable ? 'Applicable' : 'Not applicable'),
                'Assembly receipt' => $r->receipt ? $r->receipt_on : null, 'Lead days' => $lead, 'Lead group' => $bucket, 'Technician' => $r->technician_by,
                'Actuator painting' => $r->act_paint_na ? 'NA' : $r->act_paint_on, 'Valve painting' => $r->valve_paint_na ? 'NA' : $r->valve_paint_on,
                'Valve calibrated' => $r->valve_calibration_on, 'Assembly completed' => $this->floor->completedOn($r->serial_no)?->toDateString(),
                'Last AIR' => $aan->aan_no ?? null, 'AIR date' => $aan->aan_date ?? null,
            ];
        });
    }

    /** Where one serial stands in assembly (desktop "Assembly status", a. to j.), for reports outside this service. */
    public function stage(string $serial): string
    {
        $r = DB::table('mrp_serials as s')->leftJoin('asm_wip_details as wd', 'wd.serial_no', '=', 's.serial_no')->leftJoin('asm_running_cards as rc', 'rc.serial_no', '=', 's.serial_no')
            ->where('s.serial_no', $serial)->first(['s.serial_no', 'wd.receipt', 'wd.valve_paint_na', 'wd.valve_paint_by', 'rc.data']);

        return $r ? $this->ladder($r, $this->lastValveAan($serial)) : '';
    }

    private function lastValveAan(string $serial): ?object
    {
        return DB::table('asm_aans as a')->join('str_issue_orders as o', 'o.iss_no', '=', 'a.iss_no')->where('a.serial_no', $serial)
            ->where('o.system_generated', true)->where('o.completed', '<>', IssueService::CANCELLED)->orderByDesc('a.aan_no')
            ->first(['a.aan_no', 'a.aan_date', 'a.init_acc_qty', 'a.init_ret_qty', 'a.qty_acc', 'a.qty_ret']);
    }

    private function ladder(object $r, ?object $aan): string
    {
        $card = json_decode((string) $r->data, true) ?: [];
        // pressure test witnesses moved from Functional tests to the Factory acceptance tests tab
        $signed = fn (string $k) => (($card['fat']['s'][$k] ?? $card['functional']['s'][$k] ?? [])['by'] ?? '') !== '';
        $accepted = (float) ($aan->qty_acc ?? 0) + (float) ($aan->init_acc_qty ?? 0) > 0;
        $returned = (float) ($aan->qty_ret ?? 0) + (float) ($aan->init_ret_qty ?? 0) > 0;
        $painted = ($r->valve_paint_na && ! $r->valve_paint_by) || (! $r->valve_paint_na && $r->valve_paint_by);

        return match (true) {
            $accepted && ! $this->aans->tpiCleared($r->serial_no) => 'i. Waiting for TPI',
            $accepted => 'j. Ready for FG',
            $returned => 'g. Return AIR',
            $aan !== null => 'h. AIR raised',
            $painted && $signed('valve_calibration') && $signed('seat_test') => 'f. Assembly completed',
            $signed('valve_calibration') && $signed('seat_test') => 'e. Accessories completed',
            $signed('seat_test') => 'd. Seat leak completed',
            $signed('accessories') => 'b. Accessories tubing completed',
            $signed('valve_assembled') => 'a. Valve sub assembly completed',
            (bool) $r->receipt => 'c. Kit',
            default => '',
        };
    }

    /** Actuators (part numbers 1060, 1062, 1063) on the BOMs of open serials not yet despatched. @return Collection<int, array<string, mixed>> */
    public function actuators(int $unit): Collection
    {
        return DB::table('mrp_serials as s')->tap($this->schedule())
            ->join('bom_assembly_lines as b', 'b.bom_no', '=', 's.bom_no')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'b.part_number')
            ->where('s.unit', $unit)->whereRaw('s.qty - s.despatch_qty > 0')->whereNotIn('s.status', [4, 10])
            ->where(fn ($q) => $q->where('b.part_number', 'like', '1060%')->orWhere('b.part_number', 'like', '1062%')->orWhere('b.part_number', 'like', '1063%'))
            ->orderBy('s.wo_no')->orderBy('s.serial_no')
            ->get(['cu.company_name', 's.wo_no', 's.serial_no', 's.tag_no', 's.bom_no', 'b.part_number', 'p.description', 'b.qty', DB::raw('COALESCE(ms.ms4bm_date, ms.ms4b_date, s.assembly_date) as ms4b'),
                DB::raw('COALESCE(ms.ms6bm_date, ms.ms6b_date) as ms6b'), 'l.ack_delivery_date'])
            ->map(function ($r) {
                $iss = DB::table('str_issue_orders as o')->join('str_issue_order_lines as ol', 'ol.iss_no', '=', 'o.iss_no')->where('o.serial_no', $r->serial_no)
                    ->where('o.system_generated', false)->where('o.completed', '<>', IssueService::CANCELLED)->where('ol.part_number', $r->part_number)
                    ->selectRaw('SUM(ol.qty_required) as req, SUM(ol.qty_issued) as iss')->first();

                return ['Customer' => $r->company_name, 'WO number' => $r->wo_no, 'Serial number' => $r->serial_no, 'Tag number' => $r->tag_no, 'BOM number' => $r->bom_no,
                    'Part number' => $r->part_number, 'Description' => $r->description, 'Quantity' => (float) $r->qty, 'Sub assembly order required' => $iss->req !== null ? (float) $iss->req : null,
                    'Sub assembly order issued' => $iss->iss !== null ? (float) $iss->iss : null, 'Kit issue (MS-4B)' => $r->ms4b, 'Ex-works shipment (MS-6B)' => $r->ms6b,
                    'Customer agreed delivery' => $r->ack_delivery_date];
            });
    }

    /**
     * Parts issued against each serial, and the cluster (X) lines of its BOM, with the customer's part code.
     *
     * @param  array<string, string>  $f  customer, wo, serial, part
     * @return Collection<int, array<string, mixed>>
     */
    public function spares(int $unit, array $f): Collection
    {
        $filter = function ($q, string $part) use ($f) {
            foreach (['customer' => 'cu.company_name', 'wo' => 's.wo_no', 'serial' => 's.serial_no', 'part' => $part] as $k => $col) {
                if (trim((string) ($f[$k] ?? '')) !== '') {
                    $q->where($col, 'like', '%'.trim((string) $f[$k]).'%');
                }
            }
        };
        $issued = DB::table('str_issue_orders as o')->join('str_issue_order_lines as ol', 'ol.iss_no', '=', 'o.iss_no')->join('mrp_serials as s', 's.serial_no', '=', 'o.serial_no')
            ->tap($this->schedule())->where('s.unit', $unit)->where('ol.qty_issued', '>', 0)->where('ol.part_number', '<>', '')->tap(fn ($q) => $filter($q, 'ol.part_number'))
            ->select(['ol.part_number', 'l.po_sl_no', 'ol.qty_issued as qty', 'cu.company_name', 'w.customer_po_no', 's.wo_no', 's.serial_no']);
        $bom = DB::table('mrp_serials as s')->join('bom_assembly_lines as b', 'b.bom_no', '=', 's.bom_no')->tap($this->schedule())
            ->where('s.unit', $unit)->where('b.part_type', 'X')->where('b.qty', '>', 0)->tap(fn ($q) => $filter($q, 'b.part_number'))
            ->select(['b.part_number', 'l.po_sl_no', 'b.qty', 'cu.company_name', 'w.customer_po_no', 's.wo_no', 's.serial_no']);

        return DB::query()->fromSub($issued->unionAll($bom), 'd')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'd.part_number')
            ->leftJoin('bom_part_codes as pc', fn ($j) => $j->on('pc.part_code', '=', 'p.part_code')->where('pc.kind', 'C'))
            ->orderBy('d.company_name')->orderBy('d.wo_no')->orderBy('d.serial_no')->orderBy('d.part_number')->limit(5000)
            ->get(['d.*', 'p.description', 'pc.suggested_part_code'])
            ->map(fn ($r) => ['Part number' => $r->part_number, 'PO sl no' => $r->po_sl_no, 'Description' => $r->description, 'Quantity' => (float) $r->qty,
                'Customer part code' => $r->suggested_part_code, 'Customer' => $r->company_name, 'Customer PO' => $r->customer_po_no, 'WO number' => $r->wo_no, 'Serial number' => $r->serial_no]);
    }

    /** AIRs of sub-assembly and change-assembly orders (types 3, 4, 6) in the period, with the valve order that uses the part. */
    public function subAssembly(int $unit, string $from, string $to): Collection
    {
        return DB::table('asm_aans as a')->join('str_issue_orders as o', 'o.iss_no', '=', 'a.iss_no')
            ->where('a.unit', $unit)->whereIn('o.iss_type', [3, 4, 6])->whereBetween('a.aan_date', [$from, $to])->orderBy('a.aan_date')->orderBy('a.aan_no')
            ->get(['a.iss_no', 'o.iss_date', 'a.aan_no', 'a.aan_date', 'a.act_serial_no', 'o.serial_no', 'o.part_number', 'a.store_on', 'o.iss_type'])
            ->map(function ($r) {
                $valve = $r->serial_no ? DB::table('str_issue_orders as v')->join('str_issue_order_lines as vl', 'vl.iss_no', '=', 'v.iss_no')->where('v.serial_no', $r->serial_no)
                    ->where('v.system_generated', true)->where('v.completed', '<>', IssueService::CANCELLED)->where('vl.part_number', $r->part_number)
                    ->first(['v.iss_no', 'vl.qty_required', 'vl.qty_issued']) : null;

                return ['Assembly order' => $r->iss_no, 'Order date' => $r->iss_date, 'AIR number' => $r->aan_no, 'AIR date' => $r->aan_date, 'Actuator serial number' => $r->act_serial_no,
                    'Serial number' => $r->serial_no, 'Part number' => $r->part_number, 'Stores received' => $r->store_on,
                    'Order type' => (int) $r->iss_type === 4 ? 'Change assembly' : 'Sub assembly', 'Valve assembly order' => $valve->iss_no ?? null,
                    'Valve order required' => $valve ? (float) $valve->qty_required : null, 'Valve order issued' => $valve ? (float) $valve->qty_issued : null];
            });
    }

    /**
     * Assembly order status (desktop assyrep): pending orders raised in the period, or orders completed in it. A valve order is
     * complete when its quantity is accepted (completed date: last final inspection), a sub / change assembly order when stores
     * received it (last stores receipt), a miscellaneous order when fully issued (order date: the web keeps no issue-completed date).
     */
    public function orderStatus(int $unit, string $from, string $to, bool $completed): Collection
    {
        $orders = DB::table('str_issue_orders as o')->leftJoin('mrp_serials as s', 's.serial_no', '=', 'o.serial_no')
            ->leftJoin('work_orders as w', 'w.wo_no', '=', 'o.order_no')->leftJoin('customers as cu', 'cu.id', '=', 'w.customer_id')
            ->leftJoin('work_order_lines as l', 'l.serial_no', '=', 'o.serial_no')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'o.part_number')
            ->where('o.unit', $unit)->where('o.completed', '<>', IssueService::CANCELLED)
            ->orderByDesc('o.iss_no')
            ->get(['o.iss_no', 'o.iss_date', 'o.order_no', 'o.serial_no', 'o.iss_type', 'o.system_generated', 'o.part_number', 'o.ord_qty', 'o.acc_qty', 'o.store_recd_qty', 'o.status', 'o.due_date',
                'o.ordered_by_code', 's.spare', 's.tag_no', 'cu.company_name', 'l.description', 'p.description as part_description']);
        $aans = DB::table('asm_aans')->whereIn('iss_no', $orders->pluck('iss_no'))->orderBy('aan_no')->get()->groupBy('iss_no');
        $in = fn ($d) => $d !== null && $d >= $from && $d <= $to;

        return $orders->flatMap(function ($o) use ($aans, $in, $completed) {
            $list = $aans->get($o->iss_no, collect());
            $sub = in_array((int) $o->iss_type, [3, 4, 6], true);
            [$done, $doneOn] = match (true) {
                $sub => [(float) $o->store_recd_qty >= (float) $o->ord_qty && (float) $o->ord_qty > 0, $list->max('store_on')],
                (bool) $o->system_generated => [(float) $o->ord_qty > 0 && (float) $o->acc_qty >= (float) $o->ord_qty, $list->max('final_on')],
                default => [(int) $o->status === 1, $o->iss_date],
            };
            if ($completed ? ! ($done && $in($doneOn)) : ($done || ! $in($o->iss_date))) {
                return [];
            }
            $type = match (true) {
                (int) $o->iss_type === 4 => 'Change assembly', $sub => 'Sub assembly', ! $o->system_generated => 'Miscellaneous', $o->spare => 'Spare', default => 'Valve',
            };
            $base = ['Assembly order' => $o->iss_no, 'Order date' => $o->iss_date, 'WO number' => $o->order_no, 'Serial number' => $o->serial_no, 'Order type' => $type,
                'Tag / part number' => $sub ? $o->part_number : $o->tag_no, 'Customer' => $o->company_name, 'Description' => $sub ? $o->part_description : $o->description,
                'Order quantity' => (float) $o->ord_qty, 'Due date' => $o->due_date, 'Issued status' => match ((int) $o->status) {
                    1 => 'Completed', 2 => 'Partially issued', default => 'Not issued'
                },
                'Raised by' => $o->ordered_by_code, 'Completed' => $done ? $doneOn : null];
            $air = fn ($a) => ['AIR number' => $a->aan_no ?? null, 'AIR date' => $a->aan_date ?? null, 'Actuator serial number' => $a->act_serial_no ?? null,
                'AIR quantity' => isset($a->qty_recd) ? (float) $a->qty_recd : null, 'Inspected date' => $a->final_on ?? $a->init_on ?? null, 'Inspected by' => $a->final_by_code ?? $a->init_by_code ?? null,
                'Certification pack' => $a === null ? null : ($a->cert_pack ? 'Y' : 'N'), 'QA remarks' => $a->qa_remarks ?? null];

            return $list->isEmpty() ? [$base + $air(null)] : $list->map(fn ($a) => $base + $air($a))->all();
        })->values();
    }

    /** Assembly return note reasons (desktop Assembly_Return_Note_Reasons): stores received / not received / all. */
    public function returnReasons(int $unit, string $from, string $to, string $which): Collection
    {
        return DB::table('str_return_notes as r')->where('r.unit', $unit)->whereBetween('r.ret_date', [$from, $to])
            ->when($which === 'received', fn ($q) => $q->where('r.accepted', true))->when($which === 'pending', fn ($q) => $q->where('r.accepted', false))
            ->orderByDesc('r.ret_no')->get(['r.serial_no', 'r.ret_no', 'r.ret_date', 'r.iss_no', 'r.reason', 'r.raised_by_code', 'r.accepted', 'r.accepted_on'])
            ->map(fn ($r) => ['Serial number' => $r->serial_no, 'Return number' => $r->ret_no, 'Return date' => $r->ret_date, 'Assembly order' => $r->iss_no, 'Reason for returning' => $r->reason,
                'Raised by' => $r->raised_by_code, 'Stores' => $r->accepted ? 'Received' : 'Not received', 'Stores received' => $r->accepted_on]);
    }

    /**
     * Assembly return note lines (desktop Assyreturnnoterep "Return Note - Reissue - No"), by return date (assembly raised) or
     * stores received date, with value at the stores issue line's unit value.
     */
    public function returnLines(int $unit, string $from, string $to, bool $byStores): Collection
    {
        return DB::table('str_return_notes as r')->join('str_return_note_lines as rl', 'rl.return_note_id', '=', 'r.id')
            ->leftJoin('str_issue_lines as il', 'il.id', '=', 'rl.issue_line_id')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'rl.part_number')
            ->where('r.unit', $unit)
            ->when($byStores, fn ($q) => $q->where('r.accepted', true)->whereBetween('r.accepted_on', [$from, $to]), fn ($q) => $q->whereBetween('r.ret_date', [$from, $to]))
            ->orderBy('r.ret_no')->orderBy('il.sno')
            ->get(['r.ret_no', 'r.ret_date', 'r.serial_no', 'r.reason', 'il.sno', 'rl.part_number', 'p.description', 'rl.qty', 'r.accepted', 'r.accepted_on', 'il.unit_value'])
            ->map(fn ($r) => ['Return note' => $r->ret_no, 'Return date' => $r->ret_date, 'Serial number' => $r->serial_no, 'Reason' => $r->reason, 'S.no' => $r->sno,
                'Part number' => $r->part_number, 'Description' => $r->description, 'Return quantity' => (float) $r->qty, 'Stores received quantity' => $r->accepted ? (float) $r->qty : 0.0,
                'Stores received' => $r->accepted ? $r->accepted_on : null, 'Value' => $r->accepted && $r->unit_value !== null ? round((float) $r->qty * (float) $r->unit_value, 2) : null]);
    }

    /** @param array<string, string> $f */
    public function run(string $report, int $unit, array $f): Collection
    {
        $from = (string) ($f['from'] ?? now()->startOfMonth()->toDateString());
        $to = (string) ($f['to'] ?? now()->toDateString());

        return match ($report) {
            'wip' => $this->wip($unit, $from, $to),
            'actuators' => $this->actuators($unit),
            'spares' => $this->spares($unit, $f),
            'subassembly' => $this->subAssembly($unit, $from, $to),
            'orders' => $this->orderStatus($unit, $from, $to, ($f['option'] ?? '') === 'completed'),
            'return_reasons' => $this->returnReasons($unit, $from, $to, (string) ($f['option'] ?? 'all')),
            'return_lines' => $this->returnLines($unit, $from, $to, ($f['option'] ?? '') === 'stores'),
            default => abort(404),
        };
    }
}

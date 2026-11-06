<?php

namespace Modules\MachineShop\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Stores\Services\IssueService;
use Modules\Stores\Services\StockService;

/**
 * Shop Order (desktop Shoporder.frm): Planning raises it, Production accepts it, Engineering advises when asked, Stores
 * issues the raw material, Production sets the route, the Daily Production Log records the work.
 */
class ShopOrderService
{
    public function __construct(private StockService $stock, private IssueService $issues) {}

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }

    public function order(int $id): object
    {
        return DB::table('ms_shop_orders')->find($id) ?? abort(404);
    }

    private function open(int $id): object
    {
        $order = $this->order($id);
        if ($order->cancel_by_code !== null) {
            $this->fail('order', 'This shop order is cancelled.');
        }

        return $order;
    }

    private function mustBePart(string $part, string $key): void
    {
        if (! DB::table('bom_part_numbers')->where('part_number', $part)->exists()) {
            $this->fail($key, "Invalid part number {$part}.");
        }
    }

    /** @param list<array{part_number: string, qty: mixed}> $materials */
    private function saveMaterials(int $orderId, array $materials): void
    {
        DB::table('ms_order_materials')->where('order_id', $orderId)->delete();
        $sno = 0;
        foreach ($materials as $m) {
            $part = trim((string) ($m['part_number'] ?? ''));
            if ($part === '') {
                continue;
            }
            $this->mustBePart($part, 'materials');
            if ((float) ($m['qty'] ?? 0) <= 0) {
                $this->fail('materials', 'Raw partnumber is empty or quantity is 0.');
            }
            DB::table('ms_order_materials')->insert(['order_id' => $orderId, 'sno' => ++$sno, 'part_number' => $part, 'qty' => (float) $m['qty']]);
        }
    }

    /** @param array<string, mixed> $h order_date, req_date, part_number, qty, serial_no */
    public function create(int $unit, array $h, array $materials, User $by): object
    {
        $part = trim((string) ($h['part_number'] ?? ''));
        if ($part === '') {
            $this->fail('part_number', 'Finish partnumber is empty.');
        }
        $this->mustBePart($part, 'part_number');
        if ((float) ($h['qty'] ?? 0) <= 0) {
            $this->fail('qty', 'Invalid quantity.');
        }
        $date = Carbon::parse($h['order_date'])->startOfDay();
        if ($date->lt($this->stock->openMonth($unit))) {
            $this->fail('order_date', 'Order date should not be less than previous month stock close date.');
        }
        $last = DB::table('ms_shop_orders')->where('unit', $unit)->max('order_date');
        if ($last !== null && Carbon::parse($last)->gt($date)) {
            $this->fail('order_date', 'Order date should not be less than previous order date.');
        }
        if (Carbon::parse($h['req_date'])->lt($date)) {
            $this->fail('req_date', 'Required completion date should not be less than order date.');
        }

        return DB::transaction(function () use ($unit, $h, $part, $date, $materials, $by) {
            $no = $this->issues->number('so', 'SO', 5, 'ms_shop_orders', 'order_no', $unit, 10001);
            $id = DB::table('ms_shop_orders')->insertGetId(['unit' => $unit, 'order_no' => $no, 'order_date' => $date->toDateString(), 'part_number' => $part, 'qty' => (float) $h['qty'], 'req_date' => $h['req_date'], 'exp_date' => $h['req_date'], 'org_exp_date' => $h['req_date'],
                'serial_no' => trim((string) ($h['serial_no'] ?? '')) ?: null, 'raised_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);
            $this->saveMaterials($id, $materials);

            return $this->order($id);
        });
    }

    public function accept(int $id, string $expDate, bool $engineering, User $by): void
    {
        $order = $this->open($id);
        if ($order->issued) {
            $this->fail('order', 'Stores has issued this order.');
        }
        DB::table('ms_shop_orders')->where('id', $id)->update(['prod_status' => $engineering && ! $order->eng_done ? 1 : 2, 'eng_required' => $engineering, 'exp_date' => $expDate, 'org_exp_date' => $expDate, 'prod_by_code' => $this->code($by), 'updated_at' => now()]);
    }

    public function engineering(int $id, array $materials, User $by): void
    {
        $order = $this->open($id);
        if ($order->issued) {
            $this->fail('order', 'Stores has issued this order.');
        }
        DB::transaction(function () use ($id, $materials, $by) {
            $this->saveMaterials($id, $materials);
            DB::table('ms_shop_orders')->where('id', $id)->update(['prod_status' => 2, 'eng_done' => true, 'eng_by_code' => $this->code($by), 'updated_at' => now()]);
        });
    }

    /** @param array<int|string, array{qty: mixed, heat_no?: ?string}> $lines material id => what Stores gives */
    public function issue(int $id, string $issueDate, array $lines, User $by): void
    {
        $order = $this->open($id);
        if ((int) $order->prod_status !== 2) {
            $this->fail('issue', 'Production has not accepted this order.');
        }
        if ($order->issued) {
            $this->fail('issue', 'Store issue is already done.');
        }
        $date = Carbon::parse($issueDate)->startOfDay();
        $this->stock->assertDateOpen($order->unit, $date, 'issue_date');
        $wanted = array_filter($lines, fn ($l) => (float) ($l['qty'] ?? 0) > 0);
        if ($wanted === []) {
            $this->fail('issue', 'Issued by or issue qty is empty.');
        }
        $code = $this->code($by);
        DB::transaction(function () use ($order, $id, $date, $wanted, $code) {
            foreach ($wanted as $lineId => $l) {
                $m = DB::table('ms_order_materials')->where('id', $lineId)->where('order_id', $id)->first() ?? $this->fail('issue', 'Order changed. Kindly reopen it.');
                $value = (float) DB::table('str_stock')->where('unit', $order->unit)->where('part_number', $m->part_number)->value('unit_value');
                $this->stock->post($order->unit, $m->part_number, 'shop_issue', 0, (float) $l['qty'], $date, ['doc_no' => $order->order_no, 'line' => $m->sno, 'by' => $code]);
                DB::table('ms_order_materials')->where('id', $m->id)->update(['issued_qty' => (float) $l['qty'], 'heat_no' => trim((string) ($l['heat_no'] ?? '')) ?: null, 'unit_value' => $value, 'issued_by_code' => $code, 'issued_on' => $date->toDateString()]);
            }
            DB::table('ms_shop_orders')->where('id', $id)->update(['issued' => true, 'updated_at' => now()]);
        });
    }

    /** @param list<array{op_code: string, machine_code: string, run_time: mixed, set_time: mixed}> $operations in order */
    public function saveRouting(int $id, array $operations, User $by): void
    {
        $order = $this->open($id);
        $rates = DB::table('ms_machines')->pluck('hourly_cost', 'code');
        $known = DB::table('ms_operations')->pluck('code')->flip();
        $done = DB::table('ms_op_entries')->where('order_id', $id)->pluck('op_code', 'seq');
        $rows = [];
        foreach (array_values($operations) as $i => $o) {
            $sno = $i + 1;
            if (! isset($known[$o['op_code'] ?? ''])) {
                $this->fail('routing', 'Operation code is empty.');
            }
            if (! isset($rates[$o['machine_code'] ?? ''])) {
                $this->fail('routing', 'Machine code is empty.');
            }
            if (($o['run_time'] ?? '') === '' || ($o['set_time'] ?? '') === '') {
                $this->fail('routing', ($o['run_time'] ?? '') === '' ? 'Run time is empty.' : 'Setting time is empty.');
            }
            $minutes = (float) $o['run_time'] + (float) $o['set_time'] / max(1.0, (float) $order->qty);
            $rows[] = ['order_id' => $id, 'sno' => $sno, 'op_code' => $o['op_code'], 'machine_code' => $o['machine_code'], 'run_time' => (float) $o['run_time'], 'set_time' => (float) $o['set_time'], 'est_cost' => round($minutes * (float) $rates[$o['machine_code']] / 60, 2), 'by_code' => $this->code($by)];
        }
        foreach ($done as $seq => $op) {
            $kept = collect($rows)->firstWhere('sno', (int) $seq);
            if ($kept === null || $kept['op_code'] !== $op) {
                $this->fail('routing', 'Operation is already in progress.');
            }
        }
        if ($rows === []) {
            $this->fail('routing', 'Operation code is empty.');
        }
        DB::transaction(function () use ($id, $rows) {
            DB::table('ms_order_operations')->where('order_id', $id)->delete();
            DB::table('ms_order_operations')->insert($rows);
            DB::table('ms_shop_orders')->where('id', $id)->update(['est_cost' => array_sum(array_column($rows, 'est_cost')), 'updated_at' => now()]);
        });
    }

    /** What can still be worked at a step: what came good from the step before, less what was already done here. */
    public function pendingAt(object $order, int $seq, bool $rework = false): float
    {
        $entries = DB::table('ms_op_entries')->where('order_id', $order->id);
        if ($rework) {
            return (float) (clone $entries)->where('seq', $seq)->where('rework', false)->sum('rw_qty') - (float) (clone $entries)->where('seq', $seq)->where('rework', true)->sum('qty');
        }
        $previous = DB::table('ms_order_operations')->where('order_id', $order->id)->where('sno', '<', $seq)->max('sno');
        $in = $previous === null ? (float) $order->qty : (float) (clone $entries)->where('seq', $previous)->sum('acc_qty');
        if ($previous !== null && (int) $order->sc_to_seq === (int) $previous) {
            $in += (float) $order->grn_acc_qty; // came back good from the sub-contractor
        }
        $outside = (int) $order->sc_from_seq === $seq ? (float) $order->sc_dc_qty - (float) $order->sc_ret_dc_qty : 0.0;

        return $in - $outside - (float) (clone $entries)->where('seq', $seq)->where('rework', false)->sum('qty');
    }

    /**
     * Daily Production Log Sheet: one operator's work on one step. It updates the shop order at once.
     *
     * @param  array<string, mixed>  $h  log_date, shift, operator_code, order_no, seq, op_qty, acc_qty, rw_qty, rej_qty, not_completed_qty, start_at, end_at, setting_min, breakdown_min, rework, remarks
     */
    public function log(int $unit, array $h, User $by): object
    {
        $order = DB::table('ms_shop_orders')->where('unit', $unit)->where('order_no', trim((string) ($h['order_no'] ?? '')))->first();
        if ($order === null) {
            $this->fail('order_no', 'Shop order should not be blank.');
        }
        $this->open($order->id);
        if (! in_array((string) ($h['shift'] ?? ''), ['G', '1', '2'], true)) {
            $this->fail('shift', 'Shift should be G / 1 / 2.');
        }
        if (trim((string) ($h['operator_code'] ?? '')) === '') {
            $this->fail('operator_code', 'Operator name should not be blank.');
        }
        $op = DB::table('ms_order_operations')->where('order_id', $order->id)->where('sno', (int) ($h['seq'] ?? 0))->first();
        if ($op === null) {
            $this->fail('seq', 'Operation should not be blank.');
        }
        $opQty = (float) ($h['op_qty'] ?? 0);
        [$acc, $rw, $rej, $notDone] = [(float) ($h['acc_qty'] ?? 0), (float) ($h['rw_qty'] ?? 0), (float) ($h['rej_qty'] ?? 0), (float) ($h['not_completed_qty'] ?? 0)];
        if ($opQty <= 0) {
            $this->fail('op_qty', 'Operation quantity should not be blank.');
        }
        if (abs($acc + $rw + $rej + $notDone - $opQty) > 0.0005) {
            $this->fail('op_qty', 'Operation quantity not matched with accept + rework + reject + not completed quantity.');
        }
        $date = Carbon::parse($h['log_date'])->startOfDay();
        if ($date->lt(Carbon::parse($order->order_date))) {
            $this->fail('log_date', 'Operation date should be greater than order date.');
        }
        $rework = (bool) ($h['rework'] ?? false);
        $done = $opQty - $notDone;
        $pending = $this->pendingAt($order, $op->sno, $rework);
        if ($done > $pending + 0.0005) {
            $this->fail('op_qty', $rework ? 'Rework qty check: only '.$pending.' to rework.' : "Pending operation qty is {$pending}.");
        }
        $start = ($h['start_at'] ?? '') ? Carbon::parse($h['start_at']) : null;
        $end = ($h['end_at'] ?? '') ? Carbon::parse($h['end_at']) : null;
        if ($start !== null && $end !== null && $end->lt($start)) {
            $this->fail('end_at', 'End time is before the start time.');
        }
        $setting = (int) ($h['setting_min'] ?? 0);
        $breakdown = (int) ($h['breakdown_min'] ?? 0);
        $cycle = $start !== null && $end !== null ? max(0, (int) $start->diffInMinutes($end) - $setting - $breakdown) : 0;
        $operator = trim($h['operator_code']);

        return DB::transaction(function () use ($unit, $h, $order, $op, $date, $opQty, $acc, $rw, $rej, $notDone, $start, $end, $setting, $breakdown, $cycle, $rework, $done, $operator, $by) {
            $id = DB::table('ms_log_sheet')->insertGetId(['unit' => $unit, 'log_date' => $date->toDateString(), 'shift' => (string) $h['shift'], 'operator_code' => $operator, 'order_no' => $order->order_no, 'seq' => $op->sno, 'machine_code' => $op->machine_code, 'op_code' => $op->op_code, 'part_number' => $order->part_number,
                'op_qty' => $opQty, 'acc_qty' => $acc, 'rw_qty' => $rw, 'rej_qty' => $rej, 'not_completed_qty' => $notDone, 'start_at' => $start, 'end_at' => $end, 'setting_min' => $setting, 'breakdown_min' => $breakdown, 'cycle_min' => $cycle, 'rework' => $rework, 'posted' => $done > 0,
                'remarks' => trim((string) ($h['remarks'] ?? '')) ?: null, 'entered_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);
            if ($done > 0) {
                $rate = (float) DB::table('ms_machines')->where('code', $op->machine_code)->value('hourly_cost');
                DB::table('ms_op_entries')->insert(['order_id' => $order->id, 'seq' => $op->sno, 'op_code' => $op->op_code, 'machine_code' => $op->machine_code, 'qty' => $done, 'acc_qty' => $acc, 'rw_qty' => $rw, 'rej_qty' => $rej, 'rework' => $rework, 'op_date' => $date->toDateString(), 'shift' => (string) $h['shift'], 'operator_code' => $operator,
                    'act_run' => round($cycle / $done, 2), 'act_set' => round($setting / $done, 2), 'act_cost' => round(($cycle + $setting) / $done * $rate / 60, 2), 'remarks' => trim((string) ($h['remarks'] ?? '')) ?: null, 'log_id' => $id]);
                $this->recalculate($order->id);
            }

            return DB::table('ms_log_sheet')->find($id);
        });
    }

    /** Quality can correct a step's result; the three must still add up. */
    public function quality(int $entryId, float $acc, float $rw, float $rej, User $by): void
    {
        $entry = DB::table('ms_op_entries')->find($entryId) ?? abort(404);
        if (abs($acc + $rw + $rej - (float) $entry->qty) > 0.0005) {
            $this->fail('quality', 'Accepted or rework or rejection error.');
        }
        $others = (float) DB::table('ms_op_entries')->where('order_id', $entry->order_id)->where('id', '!=', $entryId)->sum('rej_qty');
        $order = $this->order($entry->order_id);
        $defects = (float) DB::table('ms_srns')->where('order_no', $order->order_no)->selectRaw('COALESCE(SUM(scrap_qty + nrdc_qty), 0) as q')->value('q');
        if ($others + $rej < (float) $order->crn_qty + $defects - 0.0005) {
            $this->fail('quality', 'CRN quantity is greater than rejection qty.');
        }
        DB::transaction(function () use ($entry, $acc, $rw, $rej, $by) {
            DB::table('ms_op_entries')->where('id', $entry->id)->update(['acc_qty' => $acc, 'rw_qty' => $rw, 'rej_qty' => $rej, 'qa_by_code' => $this->code($by), 'qa_on' => now()->toDateString()]);
            $this->recalculate($entry->order_id);
        });
    }

    /** Good quantity is what passed the last step, plus what came back good from a sub-contractor who did the last step. */
    public function recalculate(int $orderId): void
    {
        $order = $this->order($orderId);
        $last = (int) DB::table('ms_order_operations')->where('order_id', $orderId)->max('sno');
        $acc = (float) DB::table('ms_op_entries')->where('order_id', $orderId)->where('seq', $last)->sum('acc_qty');
        $rej = (float) DB::table('ms_op_entries')->where('order_id', $orderId)->sum('rej_qty');
        if ((int) $order->sc_to_seq === $last && $last > 0) {
            $acc += (float) $order->grn_acc_qty;
        }
        $rej += (float) $order->grn_rej_qty;
        $costs = DB::table('ms_op_entries')->where('order_id', $orderId)->where('qty', '>', 0)->groupBy('seq')->selectRaw('seq, SUM(qty * act_cost) / SUM(qty) as cost')->pluck('cost', 'seq');
        foreach ($costs as $seq => $cost) {
            DB::table('ms_order_operations')->where('order_id', $orderId)->where('sno', $seq)->update(['act_cost' => round((float) $cost, 2)]);
        }
        DB::table('ms_shop_orders')->where('id', $orderId)->update(['acc_qty' => $acc, 'rej_qty' => $rej, 'act_cost' => round((float) $costs->sum(), 2), 'updated_at' => now()]);
    }

    /** Production cancels; when Stores has issued material, Stores must then take it back. */
    public function cancel(int $id, int $reasonId, string $date, ?string $remarks, User $by): void
    {
        $order = $this->open($id);
        if (DB::table('ms_log_sheet')->where('order_no', $order->order_no)->where('op_qty', '>', 0)->exists()) {
            $this->fail('cancel', 'Order not cancelled. Log sheet is entered for this shop order.');
        }
        if (! DB::table('ms_cancel_reasons')->where('id', $reasonId)->exists()) {
            $this->fail('cancel', 'Invalid cancellation reasons.');
        }
        $values = ['cancel_reason_id' => $reasonId, 'cancel_remarks' => trim((string) $remarks) ?: null, 'updated_at' => now()];
        if ($order->issued) {
            DB::table('ms_shop_orders')->where('id', $id)->update($values + ['prod_cancel_by_code' => $this->code($by), 'prod_cancel_on' => $date]);

            return;
        }
        DB::table('ms_shop_orders')->where('id', $id)->update($values + ['prod_cancel_by_code' => $this->code($by), 'prod_cancel_on' => $date, 'cancel_by_code' => $this->code($by), 'cancel_on' => $date]);
    }

    public function storesCancel(int $id, string $date, User $by): void
    {
        $order = $this->open($id);
        if ($order->prod_cancel_by_code === null) {
            $this->fail('cancel', 'Production has not cancelled this order.');
        }
        $on = Carbon::parse($date)->startOfDay();
        $this->stock->assertDateOpen($order->unit, $on, 'cancel');
        $code = $this->code($by);
        DB::transaction(function () use ($order, $id, $on, $code) {
            foreach (DB::table('ms_order_materials')->where('order_id', $id)->where('issued_qty', '>', 0)->get() as $m) {
                $this->stock->post($order->unit, $m->part_number, 'shop_issue', (float) $m->issued_qty, 0, $on, ['doc_no' => $order->order_no, 'line' => $m->sno, 'by' => $code, 'remarks' => 'Order cancelled', 'unit_value' => (float) $m->unit_value]);
            }
            DB::table('ms_shop_orders')->where('id', $id)->update(['cancel_by_code' => $code, 'cancel_on' => $on->toDateString(), 'updated_at' => now()]);
        });
    }

    /** @param array<string, mixed> $h qty, from_seq, to_seq, req_date */
    public function requestSubcontract(int $id, array $h, User $by): void
    {
        $order = $this->open($id);
        $qty = (float) ($h['qty'] ?? 0);
        [$from, $to] = [(int) ($h['from_seq'] ?? 0), (int) ($h['to_seq'] ?? 0)];
        if ($qty <= 0 || $from <= 0 || $from > $to) {
            $this->fail('subcontract', 'Order is not updated: check the quantity and the steps.');
        }
        if ((float) $order->sc_po_qty > 0) {
            $this->fail('subcontract', 'PO is raised and no change in sequence or qty.');
        }
        if ($qty > min((float) $order->qty - (float) $order->acc_qty - (float) $order->rej_qty - (float) $order->grn_rej_qty, $this->pendingAt($order, $from)) + 0.0005) {
            $this->fail('subcontract', 'Invalid quantity.');
        }
        DB::table('ms_shop_orders')->where('id', $id)->update(['sc_flag' => true, 'sc_qty' => $qty, 'sc_from_seq' => $from, 'sc_to_seq' => $to, 'sc_req_date' => ($h['req_date'] ?? '') ?: null, 'sc_by_code' => $this->code($by), 'updated_at' => now()]);
    }

    public function cancelSubcontract(int $id): void
    {
        $order = $this->open($id);
        if ((float) $order->sc_po_qty > 0) {
            $this->fail('subcontract', 'Order cannot be deleted: a PO is raised.');
        }
        DB::table('ms_shop_orders')->where('id', $id)->update(['sc_flag' => false, 'sc_qty' => 0, 'sc_from_seq' => null, 'sc_to_seq' => null, 'updated_at' => now()]);
    }
}

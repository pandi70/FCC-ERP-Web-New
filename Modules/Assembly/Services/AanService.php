<?php

namespace Modules\Assembly\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Stores\Services\IssueService;
use Modules\Stores\Services\StockService;

/**
 * Assembly Inspection Request and Assembly Acceptance Note (desktop Airaanfrml): Assembly raises the AIR for what it built,
 * Quality accepts or returns it (initial inspection, then the final inspection once TPI is over), Stores receives it.
 * One record per AIR, numbered AAN + financial year + five digits as the desktop CreateNewaanno.
 */
class AanService
{
    public function __construct(private IssueService $issues, private StockService $stock, private FloorService $floor) {}

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }

    private function order(string $issNo): object
    {
        $order = DB::table('str_issue_orders')->where('iss_no', $issNo)->first();
        if ($order === null || (int) $order->completed === IssueService::CANCELLED) {
            throw ValidationException::withMessages(['iss_no' => 'Choose an open assembly order.']);
        }

        return $order;
    }

    private function aan(string $aanNo): object
    {
        return DB::table('asm_aans')->where('aan_no', $aanNo)->first() ?? throw ValidationException::withMessages(['aan_no' => 'Invalid AAN number.']);
    }

    /** Assemblies the kit is issued for: desktop UpdateIssReqMain, ROUND(MIN(ordqty / qtyreq * qtyiss)). */
    public function issuedAssemblies(object $order): float
    {
        $lines = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->where('qty_required', '>', 0)->get(['qty_required', 'qty_issued']);
        if ($lines->isEmpty()) {
            return 0.0;
        }

        return round($lines->min(fn ($l) => (float) $order->ord_qty * (float) $l->qty_issued / (float) $l->qty_required));
    }

    /** Quantity still to be offered: issued - offered + returned by Quality. */
    public function pending(object $order): float
    {
        return max(0.0, round($this->issuedAssemblies($order) - (float) $order->comp_qty + (float) $order->ret_qty, 3));
    }

    /** Orders with quantity ready for an AIR. */
    public function airOrders(int $unit, bool $sparesOnly = false, string $term = ''): Collection
    {
        return DB::table('str_issue_orders as o')->leftJoin('mrp_serials as s', 's.serial_no', '=', 'o.serial_no')
            ->where('o.unit', $unit)->where('o.completed', '<>', IssueService::CANCELLED)->whereRaw('o.comp_qty - o.ret_qty < o.ord_qty')
            ->when($sparesOnly, fn ($q) => $q->where('s.spare', true))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('o.iss_no', 'like', "%{$term}%")->orWhere('o.serial_no', 'like', "%{$term}%")->orWhere('o.order_no', 'like', "%{$term}%")))
            ->orderBy('o.iss_no')->limit(300)->get(['o.*', 's.tag_no', 's.spare'])
            ->map(fn ($o) => tap($o, fn ($o) => $o->pending = $this->pending($o)))->filter(fn ($o) => $o->pending > 0)->values();
    }

    /** AANs at a stage: initial, final, cert, stores or all. */
    public function list(int $unit, string $stage, string $term = ''): Collection
    {
        return DB::table('asm_aans as a')->leftJoin('asm_tpi_serials as t', 't.serial_no', '=', 'a.serial_no')->leftJoin('asm_tpi_orders as tw', 'tw.wo_no', '=', 't.wo_no')->where('a.unit', $unit)
            ->when($stage === 'initial', fn ($q) => $q->whereNull('a.init_on'))
            ->when($stage === 'final', fn ($q) => $q->whereNotNull('a.init_on')->whereNull('a.final_on')->where('a.init_acc_qty', '>', 0))
            ->when($stage === 'cert', fn ($q) => $q->whereNotNull('a.final_on')->where('a.qty_acc', '>', 0)->where('a.cert_pack', false))
            ->when($stage === 'stores', fn ($q) => $q->whereNotNull('a.final_on')->where('a.qty_acc', '>', 0)->whereNull('a.store_on'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('a.aan_no', 'like', "%{$term}%")->orWhere('a.iss_no', 'like', "%{$term}%")->orWhere('a.serial_no', 'like', "%{$term}%")->orWhere('a.wo_no', 'like', "%{$term}%")))
            ->orderByDesc('a.aan_no')->limit(300)->get(['a.*', 't.status as tpi_status', 'tw.applicable as tpi_applicable']);
    }

    /** Desktop: final inspection waits for TPI unless the serial has no schedule, TPI is not applicable, or it is completed / cancelled. */
    public function tpiCleared(?string $serial): bool
    {
        if ($serial === null || $serial === '') {
            return true;
        }
        $tpi = DB::table('asm_tpi_serials')->where('serial_no', $serial)->first();
        if ($tpi === null) {
            return true;
        }
        $applicable = DB::table('asm_tpi_orders')->where('wo_no', $tpi->wo_no)->value('applicable');
        if ($applicable !== null && ! (bool) $applicable) {
            return true;
        }

        return in_array($tpi->status, ['Completed', 'Cancelled'], true);
    }

    private function specPending(?string $serial): bool
    {
        return $serial !== null && DB::table('bom_spec_amendments')->where('serial_no', $serial)->where('cancelled', false)->whereNull('bom_no')->exists();
    }

    /** Desktop: "Work Order unit value is TBA". */
    private function assertPriced(?string $serial, string $field): void
    {
        if ($serial !== null && DB::table('work_order_lines')->where('serial_no', $serial)->where('unit_price', '<=', 0)->exists()) {
            throw ValidationException::withMessages([$field => 'Work order unit value is TBA.']);
        }
    }

    private function date(mixed $value, string $field): Carbon
    {
        try {
            $on = Carbon::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'Kindly enter a valid date.']);
        }
        if ($on->gt(now()->endOfDay())) {
            throw ValidationException::withMessages([$field => 'Date is later than today. Kindly check.']);
        }

        return $on;
    }

    private function employee(?string $code, string $field): ?string
    {
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }
        if (! DB::table('users')->where('empcode', $code)->exists()) {
            throw ValidationException::withMessages([$field => "Unknown employee {$code}."]);
        }

        return $code;
    }

    /** Desktop: a valve order offered 10 or more days after assembly was completed needs a delay reason. @param array<string, mixed> $d */
    private function assertDelayReason(object $order, Carbon $on, array $d): void
    {
        $done = $order->system_generated ? $this->floor->completedOn($order->serial_no) : null;
        if ($done !== null && $done->copy()->addDays(10)->lte($on) && (int) ($d['delay_reason_id'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['delay_reason_id' => 'Delay reason should not be empty: assembly was completed on '.$done->format('d-m-Y').'.']);
        }
    }

    /** @param array<string, mixed> $d */
    private function airFields(object $order, array $d, ?int $exceptId): array
    {
        $act = trim((string) ($d['act_serial_no'] ?? ''));
        if ($act !== '' && DB::table('asm_aans')->where('act_serial_no', $act)->when($exceptId, fn ($q) => $q->where('id', '<>', $exceptId))->exists()) {
            throw ValidationException::withMessages(['act_serial_no' => 'Actuator running serial number already exists.']);
        }
        $reason = (int) ($d['delay_reason_id'] ?? 0);
        if ($reason > 0 && ! DB::table('lookup_values')->where('list', 'aan_delay_reason')->where('legacy_id', $reason)->exists()) {
            throw ValidationException::withMessages(['delay_reason_id' => 'Choose a delay reason from the list.']);
        }
        $assembled = $this->employee($d['assembled_by_code'] ?? null, 'assembled_by_code');
        $tested = $this->employee($d['tested_by_code'] ?? null, 'tested_by_code');

        return [
            'assembled_by_code' => $assembled, 'assembled_on' => $assembled ? $this->date($d['assembled_on'] ?? now(), 'assembled_on')->toDateString() : null,
            'tested_by_code' => $tested, 'tested_on' => $tested ? $this->date($d['tested_on'] ?? now(), 'tested_on')->toDateString() : null,
            'delay_reason_id' => $reason ?: null, 'act_serial_no' => $act ?: null,
            'act_test_pressure' => is_numeric($d['act_test_pressure'] ?? null) ? (float) $d['act_test_pressure'] : null,
            'act_instrument' => mb_substr(trim((string) ($d['act_instrument'] ?? '')), 0, 100) ?: null, 'act_result' => mb_substr(trim((string) ($d['act_result'] ?? '')), 0, 200) ?: null,
            'act_allowed_leak' => mb_substr(trim((string) ($d['act_allowed_leak'] ?? '')), 0, 100) ?: null, 'act_time' => mb_substr(trim((string) ($d['act_time'] ?? '')), 0, 20) ?: null,
        ];
    }

    /**
     * Raise an AIR for quantity built on an assembly order.
     *
     * @param  array<string, mixed>  $d  qty, aan_date, assembled_by_code, assembled_on, tested_by_code, tested_on, delay_reason_id, act_*, spec_ack
     */
    public function raiseAir(int $unit, string $issNo, array $d, User $by, bool $sparesOnly = false): object
    {
        $order = $this->order($issNo);
        abort_unless((int) $order->unit === $unit, 404);
        $serial = $order->serial_no ? DB::table('mrp_serials')->where('serial_no', $order->serial_no)->first() : null;
        if ($sparesOnly && ! ($serial->spare ?? false)) {
            throw ValidationException::withMessages(['iss_no' => 'You may raise an AIR for spares only.']);
        }
        if (DB::table('str_return_notes')->where('iss_no', $issNo)->where('accepted', false)->exists()) {
            throw ValidationException::withMessages(['iss_no' => 'Assembly return note is pending.']);
        }
        $qty = (float) ($d['qty'] ?? 0);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Invalid received quantity.']);
        }
        $pending = $this->pending($order);
        if ($qty > $pending + 0.0005) {
            throw ValidationException::withMessages(['qty' => 'Quantity should not be greater than pending quantity ('.$pending.').']);
        }
        if ($order->system_generated && $serial !== null) {
            $offered = (float) DB::table('asm_aans as a')->join('str_issue_orders as o', 'o.iss_no', '=', 'a.iss_no')->where('a.serial_no', $serial->serial_no)->where('o.system_generated', true)
                ->where('o.completed', '<>', IssueService::CANCELLED)->sum(DB::raw('a.qty_recd - COALESCE(a.init_ret_qty, 0) - COALESCE(a.qty_ret, 0)'));
            if ($offered + $qty > (float) $serial->qty + 0.0005) {
                throw ValidationException::withMessages(['qty' => 'Invalid AIR quantity: AIR is already raised for this serial number.']);
            }
            $this->assertPriced($serial->serial_no, 'qty');
            if ($this->specPending($serial->serial_no) && empty($d['spec_ack'])) {
                throw ValidationException::withMessages(['spec_ack' => "Spec amendment is pending for serial number {$serial->serial_no}. Tick to raise the AIR anyway."]);
            }
        }
        $on = $this->date($d['aan_date'] ?? now(), 'aan_date');
        $this->assertDelayReason($order, $on, $d);
        $fields = $this->airFields($order, $d, null);

        return DB::transaction(function () use ($unit, $order, $qty, $on, $fields, $by) {
            $no = $this->issues->number('aan', 'AAN', 5, 'asm_aans', 'aan_no', $unit);
            DB::table('asm_aans')->insert($fields + ['unit' => $unit, 'aan_no' => $no, 'aan_date' => $on->toDateString(), 'iss_no' => $order->iss_no, 'wo_no' => $order->order_no, 'serial_no' => $order->serial_no,
                'part_number' => $order->part_number, 'qty_recd' => $qty, 'raised_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);
            $this->recompute($order->iss_no, false);

            return DB::table('asm_aans')->where('aan_no', $no)->first();
        });
    }

    /** Change an AIR before Quality has looked at it. @param array<string, mixed> $d */
    public function updateAir(string $aanNo, array $d, User $by): void
    {
        $aan = $this->aan($aanNo);
        if ($aan->init_on !== null) {
            throw ValidationException::withMessages(['qty' => 'Quality has inspected this AIR; it cannot be changed.']);
        }
        $order = $this->order($aan->iss_no);
        $qty = (float) ($d['qty'] ?? 0);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Invalid received quantity.']);
        }
        if ($qty > $this->pending($order) + (float) $aan->qty_recd + 0.0005) {
            throw ValidationException::withMessages(['qty' => 'Quantity should not be greater than pending quantity.']);
        }
        $this->assertDelayReason($order, Carbon::parse($aan->aan_date), $d);
        $fields = $this->airFields($order, $d, $aan->id);
        DB::transaction(function () use ($aan, $qty, $fields) {
            DB::table('asm_aans')->where('id', $aan->id)->update($fields + ['qty_recd' => $qty, 'updated_at' => now()]);
            $this->recompute($aan->iss_no, false);
        });
    }

    /** @param array<string, mixed> $d acc, ret, date, checks, remarks, act_serial_no */
    public function initial(string $aanNo, array $d, User $by): void
    {
        $aan = $this->aan($aanNo);
        if ($aan->final_on !== null) {
            throw ValidationException::withMessages(['acc' => 'Final inspection is done; the initial inspection cannot be changed.']);
        }
        [$acc, $ret] = [(float) ($d['acc'] ?? 0), (float) ($d['ret'] ?? 0)];
        if ($acc < 0 || $ret < 0 || abs($acc + $ret - (float) $aan->qty_recd) > 0.0005) {
            throw ValidationException::withMessages(['acc' => 'Quantity mismatch: accepted + returned must equal the AIR quantity ('.(float) $aan->qty_recd.').']);
        }
        $on = $this->date($d['date'] ?? now(), 'date');
        if ($on->lt(Carbon::parse($aan->aan_date))) {
            throw ValidationException::withMessages(['date' => 'Invalid initial inspection date: it is before the AIR.']);
        }
        if ($acc > 0) {
            $this->assertPriced($aan->serial_no, 'acc');
        }
        $act = trim((string) ($d['act_serial_no'] ?? $aan->act_serial_no));
        DB::transaction(function () use ($aan, $acc, $ret, $on, $d, $act, $by) {
            DB::table('asm_aans')->where('id', $aan->id)->update(['init_acc_qty' => $acc, 'init_ret_qty' => $ret, 'init_on' => $on->toDateString(), 'init_by_code' => $this->code($by),
                'init_checks' => json_encode($this->checks($d['checks'] ?? [])), 'qa_remarks' => mb_substr(trim((string) ($d['remarks'] ?? '')), 0, 300) ?: null, 'act_serial_no' => $act ?: null, 'updated_at' => now()]);
            $this->recompute($aan->iss_no, false);
        });
    }

    /** @param array<string, mixed> $d acc, ret, date, checks, traceability, remarks, cert_pack (yes / no) */
    public function final(string $aanNo, array $d, User $by): void
    {
        $aan = $this->aan($aanNo);
        if ($aan->init_on === null) {
            throw ValidationException::withMessages(['acc' => 'Initial inspection is not done.']);
        }
        if ($aan->store_on !== null) {
            throw ValidationException::withMessages(['acc' => 'Stores have received this AAN; it cannot be changed.']);
        }
        if (! $this->tpiCleared($aan->serial_no)) {
            throw ValidationException::withMessages(['acc' => 'TPI is not completed for this serial number.']);
        }
        [$acc, $ret] = [(float) ($d['acc'] ?? 0), (float) ($d['ret'] ?? 0)];
        if ($acc < 0 || $ret < 0 || abs($acc + $ret - (float) $aan->init_acc_qty) > 0.0005) {
            throw ValidationException::withMessages(['acc' => 'Quantity mismatch with initial QC clearance accepted quantity ('.(float) $aan->init_acc_qty.').']);
        }
        $on = $this->date($d['date'] ?? now(), 'date');
        if ($on->lt(Carbon::parse($aan->init_on))) {
            throw ValidationException::withMessages(['date' => 'Invalid final inspection date: it is before the initial inspection.']);
        }
        $order = $this->order($aan->iss_no);
        $cert = $d['cert_pack'] ?? null;
        if ($acc > 0) {
            $this->assertPriced($aan->serial_no, 'acc');
            if ($order->system_generated && $this->specPending($aan->serial_no)) {
                throw ValidationException::withMessages(['acc' => "Spec amendment is pending for serial number {$aan->serial_no}."]);
            }
            if ($order->system_generated && ! in_array($cert, ['yes', 'no'], true)) {
                throw ValidationException::withMessages(['cert_pack' => 'Choose the certification pack option.']);
            }
        }
        DB::transaction(function () use ($aan, $acc, $ret, $on, $d, $cert, $by) {
            $values = ['qty_acc' => $acc, 'qty_ret' => $ret, 'final_on' => $on->toDateString(), 'final_by_code' => $this->code($by), 'final_checks' => json_encode($this->checks($d['checks'] ?? [])),
                'traceability' => mb_substr(trim((string) ($d['traceability'] ?? '')), 0, 200) ?: null, 'updated_at' => now()];
            if (array_key_exists('remarks', $d)) {
                $values['qa_remarks'] = mb_substr(trim((string) $d['remarks']), 0, 300) ?: null;
            }
            if ($acc > 0 && $cert === 'yes') {
                $values += ['cert_pack' => true, 'cert_pack_by_code' => $this->code($by), 'cert_pack_on' => now()->toDateString()];
            }
            DB::table('asm_aans')->where('id', $aan->id)->update($values);
            $this->recompute($aan->iss_no, true);
        });
    }

    /** Desktop "Certification pack" option: mark the pack done after the final inspection. */
    public function certify(string $aanNo, User $by): void
    {
        $aan = $this->aan($aanNo);
        if ($aan->final_on === null || (float) $aan->qty_acc <= 0) {
            throw ValidationException::withMessages(['aan_no' => 'Final inspection with accepted quantity is not done.']);
        }
        DB::table('asm_aans')->where('id', $aan->id)->update(['cert_pack' => true, 'cert_pack_by_code' => $this->code($by), 'cert_pack_on' => now()->toDateString(), 'updated_at' => now()]);
    }

    /** Stores receive the accepted quantity. Sub-assembly, spare and special purpose orders put the part into stock. */
    public function receive(string $aanNo, array $d, User $by): void
    {
        $aan = $this->aan($aanNo);
        if ($aan->final_on === null || (float) $aan->qty_acc <= 0) {
            throw ValidationException::withMessages(['qty' => 'Quality has not accepted this AAN.']);
        }
        if ($aan->store_on !== null) {
            throw ValidationException::withMessages(['qty' => 'Stores have already received this AAN.']);
        }
        $qty = (float) ($d['qty'] ?? 0);
        if (abs($qty - (float) $aan->qty_acc) > 0.0005) {
            throw ValidationException::withMessages(['qty' => 'Quantity mismatch: Stores receive the accepted quantity ('.(float) $aan->qty_acc.').']);
        }
        $on = $this->date($d['date'] ?? now(), 'date');
        if ($on->lt(Carbon::parse($aan->final_on))) {
            throw ValidationException::withMessages(['date' => 'Invalid store receipt date: it is before the final inspection.']);
        }
        $order = $this->order($aan->iss_no);
        $toStock = in_array((int) $order->iss_type, config('fcc_assembly.stock_types'), true);
        if ($toStock) {
            if (! $order->part_number) {
                throw ValidationException::withMessages(['qty' => 'The assembly order has no part number to receive.']);
            }
            $this->stock->assertDateOpen($aan->unit, $on, 'date');
        }
        DB::transaction(function () use ($aan, $qty, $on, $order, $toStock, $by) {
            DB::table('asm_aans')->where('id', $aan->id)->update(['store_recd_qty' => $qty, 'store_on' => $on->toDateString(), 'store_by_code' => $this->code($by), 'updated_at' => now()]);
            if ($toStock) {
                $this->stock->post($aan->unit, $order->part_number, 'aan', $qty, 0, $on, ['doc_no' => $aan->aan_no, 'by' => $this->code($by), 'remarks' => $order->iss_no]);
            }
            $this->recompute($aan->iss_no, false);
        });
    }

    /** @return array<string, bool> */
    private function checks(mixed $checks): array
    {
        return collect(array_keys(config('fcc_assembly.checks')))->mapWithKeys(fn ($k) => [$k => (bool) (((array) $checks)[$k] ?? false)])->all();
    }

    /**
     * Totals back on the assembly order; after a final inspection, the serial's quantity through assembly and its status
     * (desktop Savewoissqty: 10 when the whole serial is accepted, else 5 unless cancelled).
     */
    private function recompute(string $issNo, bool $final): void
    {
        $t = DB::table('asm_aans')->where('iss_no', $issNo)->selectRaw('SUM(qty_recd) as comp, SUM(COALESCE(qty_acc, 0)) as acc, SUM(COALESCE(init_ret_qty, 0) + COALESCE(qty_ret, 0)) as ret, SUM(COALESCE(store_recd_qty, 0)) as store')->first();
        DB::table('str_issue_orders')->where('iss_no', $issNo)->update(['comp_qty' => (float) $t->comp, 'acc_qty' => (float) $t->acc, 'ret_qty' => (float) $t->ret, 'store_recd_qty' => (float) $t->store, 'updated_at' => now()]);
        $order = DB::table('str_issue_orders')->where('iss_no', $issNo)->first();
        if (! $final || ! $order->system_generated || ! $order->serial_no) {
            return;
        }
        $serial = DB::table('mrp_serials')->where('serial_no', $order->serial_no)->first();
        if ($serial === null) {
            return;
        }
        $fg = (float) DB::table('str_issue_orders')->where('serial_no', $order->serial_no)->where('system_generated', true)->where('completed', '<>', IssueService::CANCELLED)->sum('acc_qty');
        $status = $fg >= (float) $serial->qty - 0.0005 ? 10 : ((int) $serial->status === 4 ? 4 : 5);
        DB::table('mrp_serials')->where('id', $serial->id)->update(['fg_qty' => $fg, 'status' => $status, 'updated_at' => now()]);
    }
}

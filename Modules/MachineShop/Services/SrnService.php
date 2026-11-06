<?php

namespace Modules\MachineShop\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Stores\Services\IssueService;
use Modules\Stores\Services\StockService;

/**
 * Shop Receipt Note (desktop SRNProduction, SRNQuality): finished work comes to Stores through Quality.
 * Raised against a shop order, or against a line rejection for what Quality sent to rework in house.
 */
class SrnService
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

    /** Shop order or line rejection behind a number, with the part and what can still be received. @return array{part: string, pending: float}|null */
    public function source(int $unit, string $no): ?array
    {
        $raised = (float) DB::table('ms_srns')->where('order_no', $no)->whereNull('ret_srn_no')->sum('raised_qty');
        $so = DB::table('ms_shop_orders')->where('unit', $unit)->where('order_no', $no)->whereNull('cancel_by_code')->first();
        if ($so !== null) {
            return ['part' => $so->part_number, 'pending' => (float) $so->acc_qty + (float) $so->rej_qty - (float) $so->can_qty - (float) $so->crn_qty - $raised];
        }
        $lr = DB::table('str_line_rejections')->where('unit', $unit)->where('lr_no', $no)->first();

        return $lr === null ? null : ['part' => $lr->part_number, 'pending' => (float) $lr->qty_rework - $raised];
    }

    /** @param array<string, mixed> $h order_no, qty, heat_no, remarks, ret_srn_no (work sent back by Quality and done again) */
    public function raise(int $unit, array $h, User $by): object
    {
        $no = trim((string) ($h['order_no'] ?? ''));
        $source = $this->source($unit, $no);
        if ($source === null) {
            $this->fail('order_no', 'Invalid shop order or line rejection number.');
        }
        $qty = (float) ($h['qty'] ?? 0);
        if ($qty <= 0) {
            $this->fail('qty', 'Invalid SRN quantity.');
        }
        $retNo = trim((string) ($h['ret_srn_no'] ?? '')) ?: null;
        if ($retNo !== null) {
            $back = DB::table('ms_srns')->where('order_no', $no)->where('srn_no', $retNo)->first();
            $again = (float) DB::table('ms_srns')->where('ret_srn_no', $retNo)->sum('raised_qty');
            if ($back === null || $qty > (float) $back->return_qty - $again + 0.0005) {
                $this->fail('qty', 'Invalid SRN quantity.');
            }
        } elseif ($qty > $source['pending'] + 0.0005) {
            $this->fail('qty', 'Invalid SRN quantity: only '.max(0, $source['pending']).' is pending.');
        }

        return DB::transaction(function () use ($unit, $h, $no, $source, $qty, $retNo, $by) {
            $srn = $this->issues->number('srn', 'SRN', 6, 'ms_srns', 'srn_no', $unit, 100001);
            $id = DB::table('ms_srns')->insertGetId(['unit' => $unit, 'srn_no' => $srn, 'srn_date' => now()->toDateString(), 'order_no' => $no, 'ret_srn_no' => $retNo, 'part_number' => $source['part'], 'heat_no' => trim((string) ($h['heat_no'] ?? '')) ?: null, 'raised_qty' => $qty,
                'prod_remarks' => trim((string) ($h['remarks'] ?? '')) ?: null, 'raised_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('ms_srns')->find($id);
        });
    }

    /** @param array<string, mixed> $h qa_on, accepted_qty, scrap_qty, nrdc_qty, return_qty, process_def_qty, material_def_qty, qa_remarks, return_reason_id, return_operator_code, supplier_id */
    public function quality(int $id, array $h, User $by): void
    {
        $srn = DB::table('ms_srns')->find($id) ?? abort(404);
        if ($srn->store_received) {
            $this->fail('srn', 'SRN already received by Stores, cannot be changed.');
        }
        $date = Carbon::parse($h['qa_on'] ?? '')->startOfDay();
        if ($date->lt(Carbon::parse($srn->srn_date))) {
            $this->fail('qa_on', 'Invalid QA date.');
        }
        if ($date->gt(now())) {
            $this->fail('qa_on', 'Invalid QA date.');
        }
        if ($date->lt($this->stock->openMonth($srn->unit))) {
            $this->fail('qa_on', 'Mismatch in QA date and stock closed date.');
        }
        [$acc, $scrap, $nrdc, $ret] = [(float) ($h['accepted_qty'] ?? 0), (float) ($h['scrap_qty'] ?? 0), (float) ($h['nrdc_qty'] ?? 0), (float) ($h['return_qty'] ?? 0)];
        [$process, $material] = [(float) ($h['process_def_qty'] ?? 0), (float) ($h['material_def_qty'] ?? 0)];
        if (abs($acc + $scrap + $nrdc + $ret - (float) $srn->raised_qty) > 0.0005) {
            $this->fail('quality', 'Quantity mismatched with SRN quantity.');
        }
        if (abs($scrap + $nrdc - $process - $material) > 0.0005) {
            $this->fail('quality', 'Invalid defect quantity.');
        }
        if ($nrdc > 0 && ! ($h['supplier_id'] ?? null)) {
            $this->fail('supplier_id', 'Choose supplier for NRDC quantity.');
        }
        if ($scrap + $nrdc + $ret > 0 && ! ($h['return_reason_id'] ?? null)) {
            $this->fail('return_reason_id', 'SRN return reason should not be empty.');
        }
        $others = (float) DB::table('ms_srns')->where('order_no', $srn->order_no)->where('id', '!=', $id)->selectRaw('COALESCE(SUM(raised_qty - return_qty), 0) as q')->value('q');
        $planned = DB::table('ms_shop_orders')->where('order_no', $srn->order_no)->value('qty');
        if ($planned !== null && $others + (float) $srn->raised_qty - $ret > (float) $planned + 0.0005) {
            $this->fail('quality', 'Invalid SRN quantity for this shop order.');
        }
        DB::table('ms_srns')->where('id', $id)->update(['accepted_qty' => $acc, 'scrap_qty' => $scrap, 'nrdc_qty' => $nrdc, 'return_qty' => $ret, 'process_def_qty' => $process, 'material_def_qty' => $material, 'qa_on' => $date->toDateString(), 'qa_by_code' => $this->code($by),
            'qa_remarks' => trim((string) ($h['qa_remarks'] ?? '')) ?: null, 'return_reason_id' => ($h['return_reason_id'] ?? null) ?: null, 'return_operator_code' => ($h['return_operator_code'] ?? null) ?: null, 'supplier_id' => ($h['supplier_id'] ?? null) ?: null, 'updated_at' => now()]);
    }

    /** Stores takes it: accepted into stock, scrap and NRDC into their counts, a line rejection's rework is done. */
    public function receive(int $id, string $date, User $by): void
    {
        $srn = DB::table('ms_srns')->find($id) ?? abort(404);
        if ($srn->qa_on === null) {
            $this->fail('srn', 'Quality has not updated this SRN.');
        }
        if ($srn->store_received) {
            $this->fail('srn', 'Already received.');
        }
        $on = Carbon::parse($date)->startOfDay();
        $this->stock->assertDateOpen($srn->unit, $on, 'store_on');
        $code = $this->code($by);
        DB::transaction(function () use ($srn, $on, $code) {
            if ((float) $srn->accepted_qty > 0) {
                $lr = DB::table('str_line_rejections')->where('lr_no', $srn->order_no)->first();
                $value = $lr !== null ? (float) $lr->unit_value : (float) DB::table('ms_shop_orders')->where('order_no', $srn->order_no)->value('act_cost');
                $this->stock->post($srn->unit, $srn->part_number, 'srn', (float) $srn->accepted_qty, 0, $on, ['doc_no' => $srn->srn_no, 'by' => $code, 'unit_value' => $value > 0 ? $value : null]);
            }
            DB::table('str_stock')->insertOrIgnore(['unit' => $srn->unit, 'part_number' => $srn->part_number]);
            DB::table('str_stock')->where('unit', $srn->unit)->where('part_number', $srn->part_number)->update(['scrap' => DB::raw('scrap + '.(float) $srn->scrap_qty), 'nrdc' => DB::raw('nrdc + '.(float) $srn->nrdc_qty)]);
            DB::table('ms_srns')->where('id', $srn->id)->update(['store_received' => true, 'store_by_code' => $code, 'store_on' => $on->toDateString(), 'updated_at' => now()]);
            DB::table('str_line_rejections')->where('lr_no', $srn->order_no)->increment('rework_entered', (float) $srn->raised_qty - (float) $srn->return_qty);
        });
    }
}

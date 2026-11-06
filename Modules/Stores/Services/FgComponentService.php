<?php

namespace Modules\Stores\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Finish Goods to Components (desktop FGtocomponents.frm): an assembled serial is taken apart. Planning raises it with what
 * goes back, and the parts enter stock when Stores receives them.
 */
class FgComponentService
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

    /**
     * @param  array<string, mixed>  $h  fg_date, qty, remarks, cancel_serial
     * @param  array<int|string, mixed>  $back  order line id => quantity going back to stock
     */
    public function raise(int $unit, string $issNo, array $h, array $back, User $by): object
    {
        $order = DB::table('str_issue_orders')->where('unit', $unit)->where('iss_no', trim($issNo))->where('system_generated', true)->where('completed', '!=', IssueService::CANCELLED)->first();
        if ($order === null) {
            $this->fail('iss_no', 'Invalid assembly order number.');
        }
        if (DB::table('str_fg_components')->where('iss_no', $order->iss_no)->exists()) {
            $this->fail('iss_no', 'Already raised for this assembly order number.');
        }
        $qty = (float) ($h['qty'] ?? 0);
        if ($qty <= 0 || $qty > (float) $order->ord_qty + 0.0005) {
            $this->fail('qty', 'Finish goods to components quantity is empty for this serial number.');
        }
        $date = Carbon::parse($h['fg_date'])->startOfDay();
        if ($date->gt(now())) {
            $this->fail('fg_date', 'Invalid date.');
        }
        $lines = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->where('qty_issued', '>', 0)->orderBy('sno')->get();
        if ($lines->isEmpty()) {
            $this->fail('iss_no', 'Nothing is issued on this assembly order.');
        }
        foreach ($lines as $l) {
            if ((float) ($back[$l->id] ?? 0) > (float) $l->qty_issued + 0.0005) {
                $this->fail('lines', "Check pending quantity of {$l->part_number}.");
            }
        }

        return DB::transaction(function () use ($unit, $order, $h, $back, $qty, $date, $lines, $by) {
            $no = $this->issues->number('fgc', 'FGC', 4, 'str_fg_components', 'fg_no', $unit);
            $id = DB::table('str_fg_components')->insertGetId(['unit' => $unit, 'fg_no' => $no, 'fg_date' => $date->toDateString(), 'iss_no' => $order->iss_no, 'serial_no' => $order->serial_no, 'qty' => $qty, 'cancel_serial' => (bool) ($h['cancel_serial'] ?? false),
                'remarks' => trim((string) ($h['remarks'] ?? '')) ?: null, 'raised_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($lines as $i => $l) {
                DB::table('str_fg_component_lines')->insert(['fg_id' => $id, 'sno' => $i + 1, 'part_number' => $l->part_number, 'issued_qty' => $l->qty_issued, 'stock_qty' => (float) ($back[$l->id] ?? 0)]);
            }

            return DB::table('str_fg_components')->find($id);
        });
    }

    /** Stores receives the parts: stock rises, and the serial stops being planned for this quantity. */
    public function receive(int $id, string $date, User $by): void
    {
        $fg = DB::table('str_fg_components')->find($id) ?? abort(404);
        if ($fg->stores_on !== null) {
            $this->fail('fg', 'Finish goods is converted to components.');
        }
        $on = Carbon::parse($date)->startOfDay();
        $this->stock->assertDateOpen($fg->unit, $on, 'stores_on');
        $code = $this->code($by);
        DB::transaction(function () use ($fg, $on, $code) {
            foreach (DB::table('str_fg_component_lines')->where('fg_id', $fg->id)->where('stock_qty', '>', 0)->orderBy('sno')->get() as $l) {
                $this->stock->post($fg->unit, $l->part_number, 'fg_to_component', (float) $l->stock_qty, 0, $on, ['doc_no' => $fg->fg_no, 'line' => $l->sno, 'by' => $code, 'remarks' => $fg->serial_no]);
            }
            DB::table('str_fg_components')->where('id', $fg->id)->update(['stores_by_code' => $code, 'stores_on' => $on->toDateString(), 'updated_at' => now()]);
            $serial = DB::table('mrp_serials')->where('serial_no', $fg->serial_no);
            (clone $serial)->increment('fg_to_component_qty', (float) $fg->qty);
            if ($fg->cancel_serial) {
                (clone $serial)->update(['status' => 4, 'updated_at' => now()]);
            }
        });
    }
}

<?php

namespace Modules\Purchase\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Purchase\Models\PurchaseOrder;

/**
 * Sub-contract Order Placement (desktop POMasterSub, Purchase Order "Shoporder"): a PO for steps a shop order sends outside,
 * and the input materials of every sub-contract PO (old POSubDCPartDetails).
 */
class SubcontractService
{
    /** Shop order requests still waiting for a PO (desktop: scqty - poqty, order not finished). */
    public function requests(int $unit): Collection
    {
        return DB::table('ms_shop_orders as o')->leftJoin('ms_order_operations as a', fn ($j) => $j->on('a.order_id', '=', 'o.id')->on('a.sno', '=', 'o.sc_from_seq'))->leftJoin('ms_operations as fo', 'fo.code', '=', 'a.op_code')
            ->leftJoin('ms_order_operations as b', fn ($j) => $j->on('b.order_id', '=', 'o.id')->on('b.sno', '=', 'o.sc_to_seq'))->leftJoin('ms_operations as t', 't.code', '=', 'b.op_code')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'o.part_number')
            ->where('o.unit', $unit)->where('o.sc_flag', true)->whereNull('o.cancel_by_code')->whereRaw('o.sc_qty - o.sc_po_qty > 0')->whereRaw('o.qty - o.acc_qty - o.rej_qty > 0')->orderBy('o.sc_req_date')->orderBy('o.order_no')
            ->get(['o.order_no', 'o.part_number', 'p.description', 'o.sc_qty', 'o.sc_po_qty', 'o.sc_req_date', 'fo.name as from_op', 't.name as to_op']);
    }

    /** What the PO form starts with for a shop order request. @return array<string, mixed>|null */
    public function prefill(int $unit, string $orderNo): ?array
    {
        $r = $this->requests($unit)->firstWhere('order_no', $orderNo);

        return $r === null ? null : ['part_number' => $r->part_number, 'qty' => (float) $r->sc_qty - (float) $r->sc_po_qty, 'due_date' => (string) $r->sc_req_date, 'notes' => "{$orderNo}-From Operation - {$r->from_op}\nTo Operation - {$r->to_op}"];
    }

    /** A shop order PO carries the order's part, for no more than was requested and not yet ordered. */
    public function check(array $header, array $lines, ?string $baseNo = null): void
    {
        $no = $header['shop_order_no'] ?? null;
        if ($no === null || $no === '') {
            return;
        }
        $order = DB::table('ms_shop_orders')->where('order_no', $no)->where('sc_flag', true)->whereNull('cancel_by_code')->first();
        if ($order === null) {
            throw ValidationException::withMessages(['po' => 'Invalid shop order number for this PO.']);
        }
        if (! in_array((int) ($header['po_type'] ?? 0), config('fcc_stores.subcontract_po_types'), true)) {
            throw ValidationException::withMessages(['form.po_type' => 'A shop order PO must be a sub-contract PO.']);
        }
        $lines = array_values($lines);
        if (count($lines) !== 1 || trim((string) $lines[0]['part_number']) !== $order->part_number) {
            throw ValidationException::withMessages(['po' => "A shop order PO carries only {$order->part_number}."]);
        }
        $elsewhere = $this->orderedQty($no, $baseNo);
        if ((float) $lines[0]['qty'] > (float) $order->sc_qty - $elsewhere + 0.0005) {
            throw ValidationException::withMessages(['lines.0.qty' => 'Only '.((float) $order->sc_qty - $elsewhere).' is requested and not yet ordered.']);
        }
    }

    private function orderedQty(string $shopOrder, ?string $exceptBase = null): float
    {
        return (float) DB::table('pur_order_lines as l')->join('pur_orders as o', 'o.id', '=', 'l.order_id')->where('o.shop_order_no', $shopOrder)->where('o.status', 'open')->when($exceptBase, fn ($q) => $q->where('o.base_no', '!=', $exceptBase))->sum('l.qty');
    }

    /** After a PO is saved: input materials follow its lines, and the shop order knows what is on order. */
    public function sync(PurchaseOrder $order): void
    {
        if (! in_array((int) $order->po_type, config('fcc_stores.subcontract_po_types'), true)) {
            return;
        }
        $wanted = [];
        foreach ($order->lines()->get() as $line) {
            $inputs = $order->shop_order_no ? collect() : DB::table('bom_tree_items')->where('parent_part_number', $line->part_number)->whereColumn('child_part_number', '!=', 'parent_part_number')->where('qty', '>', 0)->orderBy('order_by')->get(['child_part_number', 'qty']);
            foreach ($inputs as $i) {
                $wanted[$line->part_number.'|'.$i->child_part_number] = ['output_part' => $line->part_number, 'input_part' => $i->child_part_number, 'qty' => round((float) $i->qty * (float) $line->qty, 3)];
            }
            if ($inputs->isEmpty()) { // the part itself goes out to be worked on
                $wanted[$line->part_number.'|'.$line->part_number] = ['output_part' => $line->part_number, 'input_part' => $line->part_number, 'qty' => (float) $line->qty];
            }
        }
        $rates = DB::table('str_stock')->where('unit', $order->unit)->whereIn('part_number', array_column($wanted, 'input_part'))->pluck('unit_value', 'part_number');
        foreach ($wanted as $m) {
            $key = ['base_no' => $order->base_no, 'output_part' => $m['output_part'], 'input_part' => $m['input_part']];
            DB::table('pur_order_sub_materials')->updateOrInsert($key, ['qty' => $m['qty'], 'unit_value' => $order->shop_order_no ? 0 : (float) ($rates[$m['input_part']] ?? 0)]);
        }
        foreach (DB::table('pur_order_sub_materials')->where('base_no', $order->base_no)->where('sent_qty', 0)->get() as $m) {
            if (! isset($wanted[$m->output_part.'|'.$m->input_part])) {
                DB::table('pur_order_sub_materials')->where('id', $m->id)->delete();
            }
        }
        if ($order->shop_order_no) {
            DB::table('ms_shop_orders')->where('order_no', $order->shop_order_no)->update(['sc_po_qty' => $this->orderedQty($order->shop_order_no), 'updated_at' => now()]);
        }
    }

    /** Goods sent on a DC or brought back: the PO's material row keeps count. */
    public function moved(string $baseNo, string $output, string $input, float $sent, float $returned = 0): void
    {
        DB::table('pur_order_sub_materials')->where('base_no', $baseNo)->where('output_part', $output)->where('input_part', $input)
            ->update(['sent_qty' => DB::raw('sent_qty + '.($sent - $returned)), 'returned_qty' => DB::raw('returned_qty + '.$returned)]);
    }
}

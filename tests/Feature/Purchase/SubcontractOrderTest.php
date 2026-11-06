<?php

namespace Tests\Feature\Purchase;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Models\LookupValue;
use Modules\MachineShop\Services\ShopOrderService;
use Modules\MachineShop\Services\SrnService;
use Modules\Mrp\Services\MrpRunner;
use Modules\Purchase\Livewire\OrderForm;
use Modules\Purchase\Livewire\SubcontractOrders;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\PurchaseOrderService;
use Modules\Purchase\Services\SubcontractService;
use Modules\Quality\Services\InspectionService;
use Modules\Stores\Livewire\DcForm;
use Modules\Stores\Models\Grn;
use Modules\Stores\Services\DcService;
use Modules\Stores\Services\GrnService;
use Modules\Stores\Services\StockService;
use Tests\TestCase;

class SubcontractOrderTest extends TestCase
{
    use RefreshDatabase;

    private const RM = '1001001-M01001';

    private const FINISH = '1001001-M01002';

    private Supplier $supplier;

    private ShopOrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-06 10:00:00');
        LookupValue::create(['list' => 'currency', 'legacy_id' => 1, 'name' => 'Indian Rupee', 'meta' => ['code' => 'INR']]);
        foreach ([self::RM, self::FINISH] as $part) {
            DB::table('bom_part_numbers')->insert(['part_number' => $part, 'description' => "Part {$part}", 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('str_settings')->insert(['unit' => 1, 'open_month' => '2026-11-01']);
        foreach ([10 => 'Quarantine', 1 => 'Quarantine Accepted', 2 => 'Reject', 3 => 'Rework'] as $id => $name) {
            DB::table('qc_status_options')->insert(['id' => $id, 'name' => $name, 'for_grn' => true]);
        }
        $this->loginAs($this->userWith(...[...array_keys(config('fcc_permissions.purchase')), ...array_keys(config('fcc_permissions.stores')), ...array_keys(config('fcc_permissions.quality')), ...array_keys(config('fcc_permissions.machineshop'))]));
        $this->supplier = new Supplier(['name' => 'Alpha Heat Treat', 'address' => 'SIDCO', 'city' => 'Chennai', 'cgst' => 9, 'sgst' => 9]);
        $this->supplier->forceFill(['code' => 'A001'])->save();
        DB::table('ms_machines')->insert(['code' => 'M001', 'name' => 'CNC Lathe', 'hourly_cost' => 300]);
        DB::table('ms_operations')->insert([['code' => 'O01', 'name' => 'Turning'], ['code' => 'O02', 'name' => 'Heat treatment'], ['code' => 'O03', 'name' => 'Grinding']]);
        $this->orders = app(ShopOrderService::class);
        app(StockService::class)->post(1, self::RM, 'adjust', 100, 0, now()->startOfDay(), ['doc_no' => 'OPEN', 'unit_value' => 50]);
    }

    private function refused(string $key, callable $action): void
    {
        try {
            $action();
            $this->fail("Expected a refusal on {$key}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    private function balance(string $part = self::FINISH): float
    {
        return app(StockService::class)->balance(1, $part);
    }

    private function header(array $changes = []): array
    {
        return $changes + ['po_date' => '2026-11-04', 'po_type' => 2, 'po_for' => 'shoporder', 'supplier_id' => $this->supplier->id, 'quote_ref' => 'Q1', 'currency_id' => 1, 'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0,
            'ship_company' => 'FCC', 'ship_address1' => 'K22', 'ship_address2' => 'SIPCOT', 'ship_city' => 'Chennai', 'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India'];
    }

    private function po(array $header, string $part, float $qty): PurchaseOrder
    {
        $service = app(PurchaseOrderService::class);

        return $service->approve($service->place($this->header($header), [['part_number' => $part, 'qty' => $qty, 'unit_value' => 100, 'due_date' => '2026-12-05']], [], auth()->user(), 1), auth()->user());
    }

    /** Three steps; step 1 done in house, step 2 asked of a sub-contractor. */
    private function shopOrder(float $qty = 10, int $from = 2, int $to = 2): object
    {
        $o = $this->orders->create(1, ['order_date' => '2026-11-02', 'req_date' => '2026-11-20', 'part_number' => self::FINISH, 'qty' => $qty], [['part_number' => self::RM, 'qty' => $qty]], auth()->user());
        $this->orders->accept($o->id, '2026-11-20', false, auth()->user());
        $line = DB::table('ms_order_materials')->where('order_id', $o->id)->value('id');
        $this->orders->issue($o->id, '2026-11-03', [$line => ['qty' => $qty]], auth()->user());
        $this->orders->saveRouting($o->id, [['op_code' => 'O01', 'machine_code' => 'M001', 'run_time' => 1, 'set_time' => 0], ['op_code' => 'O02', 'machine_code' => 'M001', 'run_time' => 1, 'set_time' => 0], ['op_code' => 'O03', 'machine_code' => 'M001', 'run_time' => 1, 'set_time' => 0]], auth()->user());
        $this->log($o, 1, $qty);
        $this->orders->requestSubcontract($o->id, ['qty' => $qty, 'from_seq' => $from, 'to_seq' => $to, 'req_date' => '2026-11-25'], auth()->user());

        return $this->orders->order($o->id);
    }

    private function log(object $o, int $seq, float $qty): void
    {
        $this->orders->log(1, ['order_no' => $o->order_no, 'log_date' => '2026-11-05', 'shift' => 'G', 'operator_code' => 'E1', 'seq' => $seq, 'op_qty' => $qty, 'acc_qty' => $qty], auth()->user());
    }

    private function dc(PurchaseOrder $po, string $input, float $qty, float $ratio = 1): object
    {
        return app(DcService::class)->raise('subcontract', 1, ['dc_date' => '2026-11-05', 'supplier_id' => $this->supplier->id, 'order_id' => $po->id], [['po_line_no' => 1, 'part_number' => $input, 'qty' => $qty, 'input_per_output' => $ratio]], auth()->user());
    }

    private function grn(PurchaseOrder $po, float $qty): Grn
    {
        return app(GrnService::class)->receive($po->fresh(), ['grn_date' => '2026-11-06', 'invoice_no' => 'INV-'.uniqid(), 'invoice_date' => '2026-11-06', 'gate_no' => 'G1', 'gate_date' => '2026-11-06'], [['line_no' => 1, 'qty' => $qty]], auth()->user());
    }

    public function test_a_request_waits_on_the_screen_until_a_po_covers_it(): void
    {
        $o = $this->shopOrder(10);
        Livewire::test(SubcontractOrders::class)->assertSee($o->order_no)->assertSee('Heat treatment');
        $this->get(route('purchase.subcontract'))->assertOk();
        $po = $this->po(['shop_order_no' => $o->order_no], self::FINISH, 4);
        $this->assertSame(4.0, (float) $this->orders->order($o->id)->sc_po_qty);
        $this->assertSame(6.0, app(SubcontractService::class)->prefill(1, $o->order_no)['qty']);
        $this->po(['shop_order_no' => $o->order_no], self::FINISH, 6);
        Livewire::test(SubcontractOrders::class)->assertSee('Shop order requests (0)')->assertSee($po->po_no);
    }

    public function test_a_shop_order_po_is_limited_to_the_request(): void
    {
        $o = $this->shopOrder(10);
        $this->refused('lines.0.qty', fn () => $this->po(['shop_order_no' => $o->order_no], self::FINISH, 11));
        $this->refused('po', fn () => $this->po(['shop_order_no' => $o->order_no], self::RM, 1));
        $this->refused('po', fn () => $this->po(['shop_order_no' => 'SO999'], self::FINISH, 1));
        $this->refused('form.po_type', fn () => $this->po(['shop_order_no' => $o->order_no, 'po_type' => 0], self::FINISH, 1));
        $this->refused('subcontract', function () use ($o) {
            $this->po(['shop_order_no' => $o->order_no], self::FINISH, 2);
            $this->orders->cancelSubcontract($o->id);
        });
    }

    public function test_an_amendment_keeps_what_was_sent_and_the_shop_order_follows(): void
    {
        $o = $this->shopOrder(10);
        $po = $this->po(['shop_order_no' => $o->order_no], self::FINISH, 6);
        $this->dc($po, self::FINISH, 2);
        $new = app(PurchaseOrderService::class)->amend($po->fresh(), $this->header(['shop_order_no' => $o->order_no]), [['part_number' => self::FINISH, 'qty' => 8, 'unit_value' => 100, 'due_date' => '2026-12-05']], [], 'Qty up', auth()->user());
        $this->assertSame(8.0, (float) $this->orders->order($o->id)->sc_po_qty);
        $m = DB::table('pur_order_sub_materials')->where('base_no', $new->base_no)->first();
        $this->assertSame([8.0, 2.0], [(float) $m->qty, (float) $m->sent_qty]);
    }

    public function test_work_at_the_subcontractor_moves_no_stock_until_the_srn(): void
    {
        $o = $this->shopOrder(10);
        $po = $this->po(['shop_order_no' => $o->order_no], self::FINISH, 10);
        $this->refused('lines', fn () => $this->dc($po, self::FINISH, 11));

        $dc = $this->dc($po, self::FINISH, 10);
        $this->assertSame(0.0, $this->balance());
        $fresh = $this->orders->order($o->id);
        $this->assertSame(10.0, (float) $fresh->sc_dc_qty);
        $this->assertSame(0.0, $this->orders->pendingAt($fresh, 2)); // the goods are out, nothing to do in house
        $this->assertSame(10.0, (float) DB::table('pur_order_sub_materials')->value('sent_qty'));

        // Two come back undone: the shop can work on them, stock stays as it is
        $line = DB::table('str_dc_lines')->where('dc_id', $dc->id)->value('id');
        app(DcService::class)->receiveBack($dc->id, ['ret_date' => '2026-11-06', 'supplier_dc_no' => 'S1', 'reason' => 'Not done'], [$line => 2], auth()->user());
        $fresh = $this->orders->order($o->id);
        $this->assertSame(0.0, $this->balance());
        $this->assertSame(2.0, (float) $fresh->sc_ret_dc_qty);
        $this->assertSame(2.0, $this->orders->pendingAt($fresh, 2));
        $this->assertSame([8.0, 2.0], [(float) DB::table('pur_order_sub_materials')->value('sent_qty'), (float) DB::table('pur_order_sub_materials')->value('returned_qty')]);

        // 8 back from the supplier: 7 good, 1 rejected. Still no stock.
        $this->refused('lines.1.qty', fn () => $this->grn($po, 9));
        $grn = $this->grn($po, 8);
        app(InspectionService::class)->save($grn->fresh(['lines', 'order']), ['qa_date' => '2026-11-06'], [1 => ['qty_accepted' => 7, 'qty_rejected' => 1]], [['line_no' => 1, 'option_id' => 2, 'qty' => 1]], auth()->user());
        $fresh = $this->orders->order($o->id);
        $this->assertSame(0.0, $this->balance());
        $this->assertSame([7.0, 1.0], [(float) $fresh->grn_acc_qty, (float) $fresh->grn_rej_qty]);
        $this->assertSame(1.0, (float) $fresh->rej_qty);
        $this->assertSame(7.0, $this->orders->pendingAt($fresh, 3)); // the next step can start

        $this->log($fresh, 3, 7);
        $done = $this->orders->order($o->id);
        $this->assertSame(7.0, (float) $done->acc_qty);
        $srns = app(SrnService::class);
        $srn = $srns->raise(1, ['order_no' => $o->order_no, 'qty' => 7], auth()->user());
        $srns->quality($srn->id, ['qa_on' => '2026-11-06', 'accepted_qty' => 7], auth()->user());
        $srns->receive($srn->id, '2026-11-06', auth()->user());
        $this->assertSame(7.0, $this->balance());
    }

    public function test_when_the_last_step_is_outside_the_grn_finishes_the_order(): void
    {
        $o = $this->shopOrder(5, 2, 3);
        $po = $this->po(['shop_order_no' => $o->order_no], self::FINISH, 5);
        $this->dc($po, self::FINISH, 5);
        $grn = $this->grn($po, 5);
        app(InspectionService::class)->save($grn->fresh(['lines', 'order']), ['qa_date' => '2026-11-06'], [1 => ['qty_accepted' => 5]], [], auth()->user());
        $this->assertSame(5.0, (float) $this->orders->order($o->id)->acc_qty);
        $this->assertSame(0.0, $this->balance());
        $this->assertSame(5.0, app(SrnService::class)->source(1, $o->order_no)['pending']);
    }

    public function test_correcting_a_gan_corrects_the_shop_order(): void
    {
        $o = $this->shopOrder(5);
        $po = $this->po(['shop_order_no' => $o->order_no], self::FINISH, 5);
        $this->dc($po, self::FINISH, 5);
        $grn = $this->grn($po, 5);
        $inspect = fn (array $q, array $entries = []) => app(InspectionService::class)->save($grn->fresh(['lines', 'order']), ['qa_date' => '2026-11-06'], [1 => $q], $entries, auth()->user());
        $inspect(['qty_accepted' => 5]);
        $inspect(['qty_accepted' => 3, 'qty_rejected' => 2], [['line_no' => 1, 'option_id' => 2, 'qty' => 2]]);
        $fresh = $this->orders->order($o->id);
        $this->assertSame([3.0, 2.0], [(float) $fresh->grn_acc_qty, (float) $fresh->grn_rej_qty]);
    }

    public function test_a_plain_subcontract_po_uses_the_bom_materials_and_moves_stock(): void
    {
        DB::table('bom_tree_items')->insert(['tree_no' => 'T1', 'parent_part_number' => self::FINISH, 'child_part_number' => self::RM, 'qty' => 2, 'part_type' => 'P', 'order_by' => 1, 'lead_days' => 0]);
        $po = $this->po(['po_for' => 'components'], self::FINISH, 10);
        $m = DB::table('pur_order_sub_materials')->first();
        $this->assertSame([self::RM, 20.0, 50.0], [$m->input_part, (float) $m->qty, (float) $m->unit_value]);

        Livewire::test(DcForm::class)->set('type', 'subcontract')->set('form.supplier_id', (string) $this->supplier->id)->set('form.order_id', (string) $po->id)
            ->assertSet('lines.0.part_number', self::RM)->assertSet('lines.0.input_per_output', 2.0)->assertSet('lines.0.qty', 20.0)->set('lines.0.qty', 6)->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(94.0, $this->balance(self::RM));
        $this->assertSame(6.0, (float) DB::table('pur_order_sub_materials')->value('sent_qty'));
    }

    public function test_a_part_with_no_tree_goes_out_itself(): void
    {
        $this->po(['po_for' => 'components'], self::RM, 3);
        $m = DB::table('pur_order_sub_materials')->first();
        $this->assertSame([self::RM, self::RM, 3.0], [$m->output_part, $m->input_part, (float) $m->qty]);
    }

    public function test_the_po_form_starts_from_the_request_and_cannot_change_the_order(): void
    {
        $o = $this->shopOrder(10);
        DB::table('pur_natures')->insert(['code' => 'JW', 'description' => 'Jobwork', 'po_kinds' => json_encode(['subcontract'])]);
        $form = Livewire::withQueryParams(['shop_order' => $o->order_no])->test(OrderForm::class)->assertSet('shopOrderNo', $o->order_no)->assertSet('form.po_type', '2')->assertSet('lines.0.part_number', self::FINISH)->assertSet('lines.0.qty', 10.0);
        $this->assertStringContainsString('From Operation - Heat treatment', $form->get('form.notes'));
        $form->set('form.supplier_id', (string) $this->supplier->id)->set('form.quote_ref', 'Q1')->set('form.nature_of_purchase', 'JW')->set('lines.0.unit_value', 100)->call('save')->assertHasNoErrors()->assertRedirect();
        $po = PurchaseOrder::first();
        $this->assertSame([$o->order_no, 2], [$po->shop_order_no, $po->po_type]);
        $this->assertSame(10.0, (float) $this->orders->order($o->id)->sc_po_qty);

        Livewire::withQueryParams(['type' => 2])->test(OrderForm::class)->assertSet('form.po_type', '2')->assertSet('shopOrderNo', '');
    }

    public function test_mrp_does_not_count_a_shop_order_twice(): void
    {
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'bom_no' => 'B1', 'qty' => 20, 'status' => 5, 'old_status' => 2, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured', 'assembly_date' => '2026-12-01']);
        DB::table('bom_assemblies')->insert(['bom_no' => 'B1', 'serial_no' => 'S-1', 'status' => 2, 'process_status' => 5, 'planned_delivery' => '2026-12-20', 'planned_by' => 'E1']);
        DB::table('bom_assembly_lines')->insert(['bom_no' => 'B1', 'sno' => 1, 'part_number' => self::FINISH, 'qty' => 1, 'part_type' => 'P', 'part_name' => '']);
        $o = $this->shopOrder(10);
        $po = $this->po(['shop_order_no' => $o->order_no], self::FINISH, 10);
        $this->dc($po, self::FINISH, 10);
        $this->grn($po, 3);

        app(MrpRunner::class)->run(1, 'test');
        $row = DB::table('mrp_shortages')->where('part_number', self::FINISH)->first();
        $this->assertSame([0.0, 10.0, 10.0], [(float) $row->inspection_qty, (float) $row->ordered_qty, (float) $row->to_order]);
    }
}

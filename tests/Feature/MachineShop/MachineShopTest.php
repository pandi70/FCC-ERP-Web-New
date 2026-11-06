<?php

namespace Tests\Feature\MachineShop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Bom\Livewire\SpecAmendments;
use Modules\MachineShop\Livewire\LogSheet;
use Modules\MachineShop\Livewire\ShopMasters;
use Modules\MachineShop\Livewire\ShopOrderForm;
use Modules\MachineShop\Livewire\ShopOrderView;
use Modules\MachineShop\Livewire\Srns;
use Modules\MachineShop\Livewire\WpsMasters;
use Modules\MachineShop\Services\ShopOrderService;
use Modules\MachineShop\Services\SrnService;
use Modules\Mrp\Services\MrpRunner;
use Modules\Purchase\Models\Supplier;
use Modules\Quality\Livewire\DcReturnQa;
use Modules\Quality\Services\LineRejectionService;
use Modules\Stores\Livewire\FgComponents;
use Modules\Stores\Livewire\IssueSlips;
use Modules\Stores\Services\DcService;
use Modules\Stores\Services\FgComponentService;
use Modules\Stores\Services\IssueService;
use Modules\Stores\Services\StockService;
use Tests\TestCase;

class MachineShopTest extends TestCase
{
    use RefreshDatabase;

    private const RM = '1001001-M01001';

    private const FINISH = '1001001-M01002';

    private ShopOrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-06 10:00:00');
        foreach ([self::RM, self::FINISH] as $part) {
            DB::table('bom_part_numbers')->insert(['part_number' => $part, 'description' => "Part {$part}", 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('str_settings')->insert(['unit' => 1, 'open_month' => '2026-11-01']);
        $this->loginAs($this->userWith(...[...array_keys(config('fcc_permissions.machineshop')), ...array_keys(config('fcc_permissions.stores')), ...array_keys(config('fcc_permissions.quality')), 'bom.assembly.view', 'bom.spec.manage']));
        DB::table('ms_machines')->insert(['code' => 'M001', 'name' => 'CNC Lathe', 'hourly_cost' => 300]);
        DB::table('ms_operations')->insert([['code' => 'O01', 'name' => 'Turning'], ['code' => 'O02', 'name' => 'Drilling']]);
        DB::table('ms_cancel_reasons')->insert(['id' => 1, 'reason' => 'RM Changes']);
        DB::table('ms_return_reasons')->insert(['id' => 1, 'reason' => 'Dimensional']);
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

    private function balance(string $part = self::RM): float
    {
        return app(StockService::class)->balance(1, $part);
    }

    private function raise(float $qty = 10, array $changes = []): object
    {
        return $this->orders->create(1, $changes + ['order_date' => '2026-11-02', 'req_date' => '2026-11-20', 'part_number' => self::FINISH, 'qty' => $qty], [['part_number' => self::RM, 'qty' => $qty]], auth()->user());
    }

    /** Raised, accepted, material issued, two-step route. */
    private function ready(float $qty = 10): object
    {
        $o = $this->raise($qty);
        $this->orders->accept($o->id, '2026-11-20', false, auth()->user());
        $line = DB::table('ms_order_materials')->where('order_id', $o->id)->value('id');
        $this->orders->issue($o->id, '2026-11-03', [$line => ['qty' => $qty, 'heat_no' => 'H1']], auth()->user());
        $this->orders->saveRouting($o->id, [['op_code' => 'O01', 'machine_code' => 'M001', 'run_time' => 10, 'set_time' => 20], ['op_code' => 'O02', 'machine_code' => 'M001', 'run_time' => 5, 'set_time' => 0]], auth()->user());

        return $this->orders->order($o->id);
    }

    private function log(object $o, int $seq, float $qty, array $changes = []): object
    {
        return $this->orders->log(1, $changes + ['order_no' => $o->order_no, 'log_date' => '2026-11-05', 'shift' => 'G', 'operator_code' => 'E1', 'seq' => $seq, 'op_qty' => $qty, 'acc_qty' => $qty], auth()->user());
    }

    public function test_a_shop_order_takes_the_old_number_and_checks_its_dates(): void
    {
        $o = $this->raise();
        $this->assertSame('SO2610001', $o->order_no);
        $this->refused('order_date', fn () => $this->raise(1, ['order_date' => '2026-11-01'])); // before the previous order
        $this->refused('order_date', fn () => $this->raise(1, ['order_date' => '2026-10-30'])); // closed month
        $this->refused('req_date', fn () => $this->raise(1, ['order_date' => '2026-11-03', 'req_date' => '2026-11-02']));
        $this->refused('part_number', fn () => $this->raise(1, ['part_number' => 'NOPE']));
        $this->refused('qty', fn () => $this->orders->create(1, ['order_date' => '2026-11-02', 'req_date' => '2026-11-20', 'part_number' => self::FINISH, 'qty' => 0], [], auth()->user()));
    }

    public function test_stores_cannot_issue_before_production_accepts_and_engineering_advises(): void
    {
        $o = $this->raise(5);
        $line = DB::table('ms_order_materials')->where('order_id', $o->id)->value('id');
        $issue = fn () => $this->orders->issue($o->id, '2026-11-03', [$line => ['qty' => 5]], auth()->user());
        $this->refused('issue', $issue);
        $this->orders->accept($o->id, '2026-11-20', true, auth()->user());
        $this->assertSame(1, (int) $this->orders->order($o->id)->prod_status);
        $this->refused('issue', $issue);

        $this->orders->engineering($o->id, [['part_number' => self::RM, 'qty' => 7]], auth()->user());
        $this->assertSame(2, (int) $this->orders->order($o->id)->prod_status);
        $line = DB::table('ms_order_materials')->where('order_id', $o->id)->first();
        $this->assertSame(7.0, (float) $line->qty);

        $this->orders->issue($o->id, '2026-11-03', [$line->id => ['qty' => 7, 'heat_no' => 'H9']], auth()->user());
        $this->assertSame(93.0, $this->balance());
        $this->refused('issue', fn () => $this->orders->issue($o->id, '2026-11-03', [$line->id => ['qty' => 1]], auth()->user()));
    }

    public function test_a_store_issue_needs_stock(): void
    {
        $o = $this->raise(200);
        $this->orders->accept($o->id, '2026-11-20', false, auth()->user());
        $line = DB::table('ms_order_materials')->where('order_id', $o->id)->value('id');
        $this->refused('stock', fn () => $this->orders->issue($o->id, '2026-11-03', [$line => ['qty' => 200]], auth()->user()));
        $this->assertFalse((bool) $this->orders->order($o->id)->issued);
    }

    public function test_the_route_is_costed_and_work_in_progress_cannot_be_changed(): void
    {
        $o = $this->ready(10);
        $this->assertSame(85.0, (float) $o->est_cost); // (10 + 20/10) min and 5 min, at 300 an hour
        $this->log($o, 1, 4);
        $this->refused('routing', fn () => $this->orders->saveRouting($o->id, [['op_code' => 'O02', 'machine_code' => 'M001', 'run_time' => 1, 'set_time' => 1]], auth()->user()));
        $this->refused('routing', fn () => $this->orders->saveRouting($o->id, [['op_code' => 'O01', 'machine_code' => 'NOPE', 'run_time' => 1, 'set_time' => 1]], auth()->user()));
        $this->refused('routing', fn () => $this->orders->saveRouting($o->id, [['op_code' => 'O01', 'machine_code' => 'M001', 'run_time' => '', 'set_time' => 1]], auth()->user()));
    }

    public function test_the_log_moves_work_step_by_step(): void
    {
        $o = $this->ready(10);
        $this->refused('op_qty', fn () => $this->log($o, 2, 1)); // nothing passed step 1 yet
        $this->refused('op_qty', fn () => $this->log($o, 1, 11));
        $this->refused('op_qty', fn () => $this->log($o, 1, 5, ['acc_qty' => 3])); // does not add up
        $this->refused('shift', fn () => $this->log($o, 1, 1, ['shift' => '3']));
        $this->refused('log_date', fn () => $this->log($o, 1, 1, ['log_date' => '2026-11-01']));

        $this->log($o, 1, 6, ['acc_qty' => 4, 'rw_qty' => 1, 'rej_qty' => 1]);
        $this->assertSame([4.0, 4.0], [$this->orders->pendingAt($o, 1), $this->orders->pendingAt($o, 2)]);
        $this->assertSame(1.0, $this->orders->pendingAt($o, 1, true));
        $this->log($o, 1, 1, ['rework' => true]);
        $this->refused('op_qty', fn () => $this->log($o, 1, 1, ['rework' => true]));
        $this->log($o, 2, 4);
        $fresh = $this->orders->order($o->id);
        $this->assertSame([4.0, 1.0], [(float) $fresh->acc_qty, (float) $fresh->rej_qty]);
    }

    public function test_not_completed_work_stays_pending_and_time_gives_the_actual_cost(): void
    {
        $o = $this->ready(10);
        $log = $this->log($o, 1, 3, ['acc_qty' => 2, 'not_completed_qty' => 1, 'start_at' => '2026-11-05 09:00', 'end_at' => '2026-11-05 10:00', 'setting_min' => 10, 'breakdown_min' => 10]);
        $this->assertSame(40, (int) $log->cycle_min);
        $this->assertSame(8.0, $this->orders->pendingAt($o, 1));
        $entry = DB::table('ms_op_entries')->where('log_id', $log->id)->first();
        $this->assertSame([2.0, 20.0, 5.0], [(float) $entry->qty, (float) $entry->act_run, (float) $entry->act_set]);
        $this->assertSame(125.0, (float) $this->orders->order($o->id)->act_cost); // 25 min per piece at 300/hour
    }

    public function test_quality_can_correct_a_step_but_it_must_add_up(): void
    {
        $o = $this->ready(2);
        $this->log($o, 1, 2);
        $this->log($o, 2, 2);
        $entry = DB::table('ms_op_entries')->where('order_id', $o->id)->where('seq', 2)->value('id');
        $this->refused('quality', fn () => $this->orders->quality($entry, 1, 0, 0, auth()->user()));
        $this->orders->quality($entry, 1, 0, 1, auth()->user());
        $fresh = $this->orders->order($o->id);
        $this->assertSame([1.0, 1.0], [(float) $fresh->acc_qty, (float) $fresh->rej_qty]);
    }

    public function test_cancelling_gives_the_material_back_through_stores(): void
    {
        $o = $this->ready(10);
        $this->refused('cancel', fn () => $this->orders->cancel($o->id, 9, '2026-11-06', null, auth()->user()));
        $this->orders->cancel($o->id, 1, '2026-11-06', 'RM wrong', auth()->user());
        $this->assertNull($this->orders->order($o->id)->cancel_by_code);
        $this->assertSame(90.0, $this->balance());
        $this->orders->storesCancel($o->id, '2026-11-06', auth()->user());
        $this->assertNotNull($this->orders->order($o->id)->cancel_by_code);
        $this->assertSame(100.0, $this->balance());
        $this->refused('order', fn () => $this->log($o, 1, 1));
    }

    public function test_an_order_with_logged_work_cannot_be_cancelled_and_one_not_issued_cancels_at_once(): void
    {
        $o = $this->ready(10);
        $this->log($o, 1, 1);
        $this->refused('cancel', fn () => $this->orders->cancel($o->id, 1, '2026-11-06', null, auth()->user()));
        $other = $this->raise(1, ['order_date' => '2026-11-06']);
        $this->orders->cancel($other->id, 1, '2026-11-06', null, auth()->user());
        $this->assertNotNull($this->orders->order($other->id)->cancel_by_code);
    }

    public function test_a_subcontract_request_is_limited_to_what_is_pending(): void
    {
        $o = $this->ready(10);
        $this->log($o, 1, 4);
        $ask = fn (float $qty) => $this->orders->requestSubcontract($o->id, ['qty' => $qty, 'from_seq' => 2, 'to_seq' => 2, 'req_date' => '2026-11-20'], auth()->user());
        $this->refused('subcontract', fn () => $ask(5));
        $ask(4);
        $this->assertTrue((bool) $this->orders->order($o->id)->sc_flag);
        DB::table('ms_shop_orders')->where('id', $o->id)->update(['sc_po_qty' => 4]);
        $this->refused('subcontract', fn () => $this->orders->cancelSubcontract($o->id));
    }

    private function finished(float $qty = 5): object
    {
        $o = $this->ready($qty);
        $this->log($o, 1, $qty);
        $this->log($o, 2, $qty);

        return $this->orders->order($o->id);
    }

    private function qa(object $srn, array $changes): void
    {
        app(SrnService::class)->quality($srn->id, $changes + ['qa_on' => '2026-11-06'], auth()->user());
    }

    public function test_an_srn_goes_through_quality_into_stock(): void
    {
        $o = $this->finished(5);
        $srns = app(SrnService::class);
        $raise = fn (float $qty) => $srns->raise(1, ['order_no' => $o->order_no, 'qty' => $qty], auth()->user());
        $this->refused('qty', fn () => $raise(6));
        $srn = $raise(5);
        $this->assertSame('SRN26100001', $srn->srn_no);
        $this->refused('srn', fn () => $srns->receive($srn->id, '2026-11-06', auth()->user())); // Quality first

        $this->refused('quality', fn () => $this->qa($srn, ['accepted_qty' => 4]));
        $this->refused('quality', fn () => $this->qa($srn, ['accepted_qty' => 4, 'scrap_qty' => 1]));  // defect split missing
        $this->refused('return_reason_id', fn () => $this->qa($srn, ['accepted_qty' => 4, 'scrap_qty' => 1, 'process_def_qty' => 1]));
        $this->refused('supplier_id', fn () => $this->qa($srn, ['accepted_qty' => 4, 'nrdc_qty' => 1, 'material_def_qty' => 1, 'return_reason_id' => 1]));
        $this->refused('qa_on', fn () => $this->qa($srn, ['qa_on' => '2026-11-05', 'accepted_qty' => 5]));
        $this->qa($srn, ['accepted_qty' => 3, 'scrap_qty' => 1, 'return_qty' => 1, 'process_def_qty' => 1, 'return_reason_id' => 1]);

        $srns->receive($srn->id, '2026-11-06', auth()->user());
        $this->assertSame(3.0, $this->balance(self::FINISH));
        $this->assertSame(1.0, (float) DB::table('str_stock')->where('part_number', self::FINISH)->value('scrap'));
        $this->refused('srn', fn () => $srns->receive($srn->id, '2026-11-06', auth()->user()));
        $this->refused('srn', fn () => $this->qa($srn, ['accepted_qty' => 5]));

        // What Quality sent back can be raised again, once
        $this->refused('qty', fn () => $srns->raise(1, ['order_no' => $o->order_no, 'qty' => 2, 'ret_srn_no' => $srn->srn_no], auth()->user()));
        $again = $srns->raise(1, ['order_no' => $o->order_no, 'qty' => 1, 'ret_srn_no' => $srn->srn_no], auth()->user());
        $this->qa($again, ['accepted_qty' => 1]);
        $srns->receive($again->id, '2026-11-06', auth()->user());
        $this->assertSame(4.0, $this->balance(self::FINISH));
    }

    public function test_rework_in_house_comes_back_through_an_srn(): void
    {
        $lrs = app(LineRejectionService::class);
        $lr = $lrs->raise(1, ['source' => 'S', 'lr_date' => '2026-11-05', 'part_number' => self::RM, 'qty' => 3, 'remarks' => 'Crack'], auth()->user());
        $lrs->decide($lr->id, ['qa_on' => '2026-11-06', 'qa_remarks' => 'Rework', 'qty_rework' => 2, 'qty_scrap' => 1], auth()->user());
        $this->assertSame(97.0, $this->balance());
        $srns = app(SrnService::class);
        $this->assertSame(['part' => self::RM, 'pending' => 2.0], $srns->source(1, $lr->lr_no));
        $this->refused('qty', fn () => $srns->raise(1, ['order_no' => $lr->lr_no, 'qty' => 3], auth()->user()));

        $srn = $srns->raise(1, ['order_no' => $lr->lr_no, 'qty' => 2], auth()->user());
        $this->qa($srn, ['accepted_qty' => 2]);
        $srns->receive($srn->id, '2026-11-06', auth()->user());
        $this->assertSame(99.0, $this->balance());
        $this->assertSame(2.0, (float) DB::table('str_line_rejections')->where('id', $lr->id)->value('rework_entered'));
    }

    public function test_mrp_counts_shop_orders_and_srns_and_goods_waiting_for_quality(): void
    {
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'bom_no' => 'B1', 'qty' => 10, 'status' => 5, 'old_status' => 2, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured', 'assembly_date' => '2026-12-01']);
        DB::table('bom_assemblies')->insert(['bom_no' => 'B1', 'serial_no' => 'S-1', 'status' => 2, 'process_status' => 5, 'planned_delivery' => '2026-12-20', 'planned_by' => 'E1']);
        DB::table('bom_assembly_lines')->insert(['bom_no' => 'B1', 'sno' => 1, 'part_number' => self::FINISH, 'qty' => 1, 'part_type' => 'P', 'part_name' => '']);
        $o = $this->finished(4);
        app(SrnService::class)->raise(1, ['order_no' => $o->order_no, 'qty' => 3], auth()->user());

        app(MrpRunner::class)->run(1, 'test');
        $row = DB::table('mrp_shortages')->where('part_number', self::FINISH)->first();
        $this->assertSame([3.0, 1.0, 6.0], [(float) $row->inspection_qty, (float) $row->ordered_qty, (float) $row->to_order]);
        $this->assertStringContainsString($o->order_no, $row->references);
    }

    public function test_returned_goods_wait_for_quality_before_stock(): void
    {
        $s = new Supplier(['name' => 'Alpha', 'address' => 'x', 'city' => 'y']);
        $s->forceFill(['code' => 'A001'])->save();
        $dcs = app(DcService::class);
        $dc = $dcs->raise('returnable', 1, ['dc_date' => '2026-11-05', 'supplier_id' => $s->id], [['part_number' => self::RM, 'qty' => 10]], auth()->user());
        $line = DB::table('str_dc_lines')->where('dc_id', $dc->id)->value('id');
        $ret = $dcs->receiveBack($dc->id, ['ret_date' => '2026-11-06', 'supplier_dc_no' => 'S1'], [$line => 6], auth()->user());
        $this->assertSame(90.0, $this->balance());
        $back = DB::table('str_dc_return_lines')->where('dc_return_id', $ret->id)->value('id');

        $this->refused('qa', fn () => $dcs->qaReturn($ret->id, '2026-11-06', null, [$back => ['acc' => 5]], auth()->user()));
        $this->refused('qa_on', fn () => $dcs->qaReturn($ret->id, '2026-11-05', null, [$back => ['acc' => 6]], auth()->user()));
        Livewire::test(DcReturnQa::class)->assertSee($ret->ret_no)->call('open', $ret->id)->assertSet("qty.{$back}.acc", 6.0)->set("qty.{$back}.acc", 4)->set("qty.{$back}.scrap", 1)->set("qty.{$back}.nrdc", 1)->call('save')->assertHasNoErrors()->assertSee('accepted quantity is in stock');
        $this->assertSame(94.0, $this->balance());
        $this->assertSame([1.0, 1.0], [(float) DB::table('str_stock')->where('part_number', self::RM)->value('scrap'), (float) DB::table('str_stock')->where('part_number', self::RM)->value('nrdc')]);
        $this->refused('qa', fn () => $dcs->qaReturn($ret->id, '2026-11-06', null, [$back => ['acc' => 6]], auth()->user()));
    }

    private function serialOrder(bool $spare = false): object
    {
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'tag_no' => 'T1', 'spare' => $spare, 'bom_no' => 'B1', 'qty' => 1, 'status' => 2, 'old_status' => 2, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured']);
        DB::table('bom_assemblies')->insert(['bom_no' => 'B1', 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'status' => 2, 'process_status' => 2, 'stage' => 'live']);
        DB::table('bom_assembly_lines')->insert(['bom_no' => 'B1', 'sno' => 1, 'part_number' => self::RM, 'qty' => 2, 'part_type' => 'P', 'part_name' => '']);

        return app(IssueService::class)->raiseOrder(1, 'B1', ['qty' => 1, 'due_date' => '2026-11-20'], auth()->user());
    }

    public function test_a_valve_order_needs_the_kit_request_before_issue(): void
    {
        $issues = app(IssueService::class);
        $order = $this->serialOrder();
        $line = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->value('id');
        $issue = fn () => $issues->issue($order->iss_no, ['issue_date' => '2026-11-06', 'issued_to_code' => 'E1'], [$line => 2], auth()->user());
        $this->refused('lines', $issue);
        Livewire::test(IssueSlips::class)->call('requestKit', $order->iss_no)->assertSee('Kit requested');
        $this->refused('order', fn () => $issues->requestKit($order->iss_no, auth()->user()));
        $issue();
        $this->assertSame(98.0, $this->balance());
    }

    public function test_a_spare_order_needs_no_kit_request(): void
    {
        $order = $this->serialOrder(spare: true);
        $line = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->value('id');
        app(IssueService::class)->issue($order->iss_no, ['issue_date' => '2026-11-06', 'issued_to_code' => 'E1'], [$line => 1], auth()->user());
        $this->assertSame(99.0, $this->balance());
    }

    public function test_assembly_order_print(): void
    {
        $order = $this->serialOrder();
        $this->get(route('stores.assembly-orders.print', $order->iss_no))->assertOk()->assertSee('Assembly Order')->assertSee(self::RM)->assertSee('T1');
        DB::table('str_issue_orders')->where('id', $order->id)->update(['unit' => 2]);
        $this->get(route('stores.assembly-orders.print', $order->iss_no))->assertNotFound();
    }

    public function test_a_spec_amendment_holds_the_assembly_order_until_the_new_bom(): void
    {
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'bom_no' => 'B1', 'qty' => 1, 'status' => 2, 'old_status' => 2, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured']);
        DB::table('bom_assemblies')->insert(['bom_no' => 'B1', 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'status' => 2, 'process_status' => 2, 'stage' => 'live']);
        DB::table('bom_assembly_lines')->insert(['bom_no' => 'B1', 'sno' => 1, 'part_number' => self::RM, 'qty' => 1, 'part_type' => 'P', 'part_name' => '']);
        Livewire::test(SpecAmendments::class)->set('form.amendment_no', 'SA1')->set('form.serial_no', 'NOPE')->call('save')->assertHasErrors('form.serial_no')->set('form.serial_no', 'S-1')->call('save')->assertHasNoErrors()->assertSee('Waiting for BOM');
        $raise = fn () => app(IssueService::class)->raiseOrder(1, 'B1', ['qty' => 1, 'due_date' => '2026-11-20'], auth()->user());
        $this->refused('bom', $raise);

        Livewire::test(SpecAmendments::class)->call('cancel', DB::table('bom_spec_amendments')->value('id'))->assertSee('Cancelled');
        $this->assertSame('ISS2600001', $raise()->iss_no);
    }

    public function test_finish_goods_go_back_to_components_through_stores(): void
    {
        $issues = app(IssueService::class);
        $order = $this->serialOrder();
        $issues->requestKit($order->iss_no, auth()->user());
        $line = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->value('id');
        $issues->issue($order->iss_no, ['issue_date' => '2026-11-06', 'issued_to_code' => 'E1'], [$line => 2], auth()->user());
        $service = app(FgComponentService::class);
        $h = ['fg_date' => '2026-11-06', 'qty' => 1, 'cancel_serial' => true];

        $this->refused('iss_no', fn () => $service->raise(1, 'NOPE', $h, [], auth()->user()));
        $this->refused('qty', fn () => $service->raise(1, $order->iss_no, ['qty' => 2] + $h, [], auth()->user()));
        $this->refused('lines', fn () => $service->raise(1, $order->iss_no, $h, [$line => 3], auth()->user()));
        $fg = $service->raise(1, $order->iss_no, $h, [$line => 2], auth()->user());
        $this->assertSame('FGC260001', $fg->fg_no);
        $this->refused('iss_no', fn () => $service->raise(1, $order->iss_no, $h, [$line => 2], auth()->user()));
        $this->assertSame(98.0, $this->balance());

        $service->receive($fg->id, '2026-11-06', auth()->user());
        $this->assertSame(100.0, $this->balance());
        $serial = DB::table('mrp_serials')->where('serial_no', 'S-1')->first();
        $this->assertSame([1.0, 4], [(float) $serial->fg_to_component_qty, (int) $serial->status]);
        $this->refused('fg', fn () => $service->receive($fg->id, '2026-11-06', auth()->user()));
    }

    public function test_finish_goods_stop_a_new_assembly_order(): void
    {
        $order = $this->serialOrder();
        DB::table('str_issue_orders')->where('id', $order->id)->update(['completed' => 5]);
        DB::table('str_fg_components')->insert(['unit' => 1, 'fg_no' => 'FGC1', 'fg_date' => '2026-11-01', 'iss_no' => $order->iss_no, 'serial_no' => 'S-1', 'qty' => 1, 'stores_on' => '2026-11-02']);
        $this->refused('bom', fn () => app(IssueService::class)->raiseOrder(1, 'B1', ['qty' => 1, 'due_date' => '2026-11-20'], auth()->user()));
    }

    public function test_every_screen_opens_and_the_flow_works_through_them(): void
    {
        foreach (['machineshop.orders.index', 'machineshop.orders.create', 'machineshop.log', 'machineshop.srns', 'machineshop.masters', 'machineshop.wps', 'stores.fg', 'quality.dc-returns', 'bom.spec-amendments'] as $route) {
            $this->get(route($route))->assertOk();
        }
        Livewire::test(ShopOrderForm::class)->set('form.part_number', self::FINISH)->set('form.qty', 2)->set('materials.0.part_number', self::RM)->set('materials.0.qty', 2)->call('save')->assertHasNoErrors()->assertRedirect();
        $o = DB::table('ms_shop_orders')->first();
        $this->get(route('machineshop.orders.show', $o->id))->assertOk()->assertSee($o->order_no);
        $line = DB::table('ms_order_materials')->where('order_id', $o->id)->value('id');
        Livewire::test(ShopOrderView::class, ['orderId' => $o->id])->call('saveAccept')->assertHasNoErrors()->set("issue.{$line}.heat_no", 'H1')->call('saveIssue')->assertHasNoErrors()
            ->call('addOperation')->set('routing.0.op_code', 'O01')->set('routing.0.machine_code', 'M001')->set('routing.0.run_time', 5)->set('routing.0.set_time', 1)->call('saveRouting')->assertHasNoErrors();
        $this->assertSame(98.0, $this->balance());

        DB::table('employees')->insert(['empcode' => 'E1', 'name' => 'Operator', 'resigned' => false, 'created_at' => now(), 'updated_at' => now()]);
        Livewire::test(LogSheet::class)->set('orderNo', $o->order_no)->assertSee('Turning')->set('form.operator_code', 'E1')->set('form.seq', 1)->set('form.op_qty', 2)->set('form.acc_qty', 2)->call('save')->assertHasNoErrors()->assertSee('shop order is updated');
        Livewire::test(Srns::class)->set('raise.order_no', $o->order_no)->set('raise.qty', 2)->call('save')->assertHasNoErrors()->assertSee('SRN raised');
        $srn = DB::table('ms_srns')->first();
        Livewire::test(Srns::class)->call('open', $srn->id)->assertSet('qa.accepted_qty', 2.0)->call('saveQa')->assertHasNoErrors()->call('receive', $srn->id)->assertSee('received into stock');
        $this->assertSame(2.0, $this->balance(self::FINISH));
    }

    public function test_masters_save(): void
    {
        Livewire::test(ShopMasters::class)->set('machine.code', 'M001')->set('machine.name', 'Dup')->set('machine.hourly_cost', 1)->call('saveMachine')->assertHasErrors('machine.code')
            ->set('machine.code', 'M002')->call('saveMachine')->assertHasNoErrors()->assertSee('M002')->set('operation.code', 'O09')->set('operation.name', 'Boring')->call('saveOperation')->assertHasNoErrors()->assertSee('Boring');
        Livewire::test(WpsMasters::class)->set('base.description', 'Butt Weld')->call('saveBase')->assertHasNoErrors()->set('doc.wps_number', 'WPS-1')->set('doc.issue_number', 0)->call('saveDoc')->assertHasNoErrors()->set('doc.wps_number', 'WPS-1')->set('doc.issue_number', 0)->call('saveDoc')->assertHasErrors('doc.issue_number')
            ->set('doc.issue_number', 1)->call('saveDoc')->assertHasNoErrors();
        $this->assertSame([0, 1], [(int) DB::table('ms_wps_docs')->where('issue_number', 0)->value('active'), (int) DB::table('ms_wps_docs')->where('issue_number', 1)->value('active')]);
    }

    public function test_screens_of_another_unit_are_not_found(): void
    {
        $o = $this->raise();
        DB::table('ms_shop_orders')->where('id', $o->id)->update(['unit' => 2]);
        $this->get(route('machineshop.orders.show', $o->id))->assertNotFound();
        Livewire::test(FgComponents::class)->assertOk();
    }
}

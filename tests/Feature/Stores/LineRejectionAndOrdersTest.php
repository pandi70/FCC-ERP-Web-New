<?php

namespace Tests\Feature\Stores;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Mrp\Services\MrpRunner;
use Modules\Purchase\Models\Supplier;
use Modules\Quality\Livewire\LineRejectionForm;
use Modules\Quality\Services\LineRejectionService;
use Modules\Stores\Livewire\AssemblyOrders;
use Modules\Stores\Livewire\DcForm;
use Modules\Stores\Livewire\IssueSlips;
use Modules\Stores\Livewire\UnitTransfers;
use Modules\Stores\Services\DcService;
use Modules\Stores\Services\IssueService;
use Modules\Stores\Services\StockService;
use Modules\Stores\Services\UnitTransferService;
use Tests\TestCase;

class LineRejectionAndOrdersTest extends TestCase
{
    use RefreshDatabase;

    private const BODY = '1001001-M01001';

    private const BOLT = '1001001-M01002';

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-06 10:00:00');
        foreach ([self::BODY, self::BOLT] as $part) {
            DB::table('bom_part_numbers')->insert(['part_number' => $part, 'description' => "Part {$part}", 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([1, 2] as $unit) {
            DB::table('str_settings')->insert(['unit' => $unit, 'open_month' => '2026-11-01']);
        }
        $this->loginAs($this->userWith(...[...array_keys(config('fcc_permissions.stores')), ...array_keys(config('fcc_permissions.quality'))]));
        $this->supplier = new Supplier(['name' => 'Alpha', 'address' => 'SIDCO', 'city' => 'Chennai']);
        $this->supplier->forceFill(['code' => 'A001'])->save();
        app(StockService::class)->post(1, self::BODY, 'adjust', 100, 0, now()->startOfDay(), ['doc_no' => 'OPEN', 'unit_value' => 50]);
        // A live BOM of serial S-1, two units: one body, and a cluster of two bolts
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'tag_no' => 'T1', 'bom_no' => 'B1', 'qty' => 2, 'status' => 2, 'old_status' => 2, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured', 'assembly_date' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bom_assemblies')->insert(['bom_no' => 'B1', 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'status' => 2, 'process_status' => 2, 'stage' => 'live']);
        DB::table('bom_assembly_lines')->insert([['bom_no' => 'B1', 'sno' => 1, 'part_number' => self::BODY, 'qty' => 1, 'part_type' => 'P', 'part_name' => ''], ['bom_no' => 'B1', 'sno' => 2, 'part_number' => 'CL', 'qty' => 1, 'part_type' => 'X', 'part_name' => 'CLUSTER1']]);
        DB::table('bom_assembly_cluster_lines')->insert(['bom_no' => 'B1', 'cluster_no' => 'CLUSTER1', 'part_number' => self::BOLT, 'qty' => 2, 'part_type' => 'P', 'sub_level' => 1]);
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

    private function balance(string $part = self::BODY, int $unit = 1): float
    {
        return app(StockService::class)->balance($unit, $part);
    }

    private function order(float $qty = 2, array $removed = []): object
    {
        $order = app(IssueService::class)->raiseOrder(1, 'B1', ['qty' => $qty, 'due_date' => '2026-11-20', 'removed' => $removed], auth()->user());
        app(IssueService::class)->requestKit($order->iss_no, auth()->user());

        return $order;
    }

    private function lr(float $qty = 3): object
    {
        return app(LineRejectionService::class)->raise(1, ['source' => 'S', 'lr_date' => '2026-11-05', 'part_number' => self::BODY, 'qty' => $qty, 'remarks' => 'Crack'], auth()->user());
    }

    private function decide(object $lr, array $qty): void
    {
        app(LineRejectionService::class)->decide($lr->id, $qty + ['qa_on' => '2026-11-06', 'qa_remarks' => 'Checked'], auth()->user());
    }

    private function supplierOn(object $lr): void
    {
        app(LineRejectionService::class)->purchaseReview($lr->id, ['supplier_id' => $this->supplier->id], auth()->user());
    }

    public function test_an_assembly_order_is_raised_by_hand_from_a_ready_bom(): void
    {
        $service = app(IssueService::class);
        $this->assertSame(0, DB::table('str_issue_orders')->count());
        $this->assertSame(['S-1'], $service->availableBoms(1)->pluck('s.serial_no')->all());

        $this->refused('qty', fn () => $this->order(3));
        $order = $this->order(1);
        $this->assertSame(['ISS2600001', 1, 'S-1', 'B1'], [$order->iss_no, (int) $order->system_generated, $order->serial_no, $order->bom_no]);
        $lines = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->pluck('qty_required', 'part_number')->map(fn ($q) => (float) $q)->all();
        $this->assertSame([self::BODY => 1.0, self::BOLT => 2.0], $lines);

        $this->assertSame(1.0, (float) $service->availableBoms(1)->first()->balance); // one more to order
        $this->order(1);
        $this->assertSame(0, $service->availableBoms(1)->count());
        $this->refused('bom', fn () => $this->order(1));
    }

    public function test_a_part_can_be_taken_off_an_order_and_lower_tree_levels_are_left_out(): void
    {
        DB::table('bom_part_numbers')->where('part_number', self::BOLT)->update(['automation' => 1]);
        DB::table('bom_assembly_cluster_lines')->where('bom_no', 'B1')->update(['tree_no' => 'TREEA1', 'sub_level' => 2]);
        $this->assertSame([self::BODY => 2.0], app(IssueService::class)->orderParts('B1', 2));

        DB::table('bom_assembly_cluster_lines')->where('bom_no', 'B1')->update(['sub_level' => 1]);
        $order = $this->order(2, [self::BODY]);
        $this->assertSame([self::BOLT], DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->pluck('part_number')->all());
    }

    public function test_an_obsolete_part_stops_the_order(): void
    {
        DB::table('bom_part_numbers')->where('part_number', self::BOLT)->update(['part_status' => 'O']);
        $this->refused('bom', fn () => $this->order());
    }

    public function test_a_reversed_order_frees_the_bom_and_cannot_be_issued(): void
    {
        $service = app(IssueService::class);
        $order = $this->order(2);
        $line = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->where('part_number', self::BODY)->first();
        $issue = fn () => $service->issue($order->iss_no, ['issue_date' => '2026-11-06', 'issued_to_code' => 'E1'], [$line->id => 1], auth()->user());

        $issue();
        $this->refused('order', fn () => $service->reverseOrder($order->iss_no, auth()->user())); // parts are out
        DB::table('str_issue_order_lines')->where('id', $line->id)->update(['qty_issued' => 0]);
        $service->reverseOrder($order->iss_no, auth()->user());
        $this->assertSame(2.0, (float) $service->availableBoms(1)->first()->balance);
        $this->refused('lines', $issue);
        $this->refused('order', fn () => $service->reverseOrder($order->iss_no, auth()->user()));
    }

    public function test_assembly_order_screens(): void
    {
        Livewire::test(AssemblyOrders::class)->assertSee('S-1')->call('open', 'B1')->assertSee(self::BOLT)->assertSet('form.qty', 2.0)
            ->call('removePart', self::BOLT)->assertDontSee(self::BOLT)->call('restoreParts')->assertSee(self::BOLT)
            ->set('form.qty', 1)->call('save')->assertHasNoErrors()->assertSee('ISS2600001');
        Livewire::test(IssueSlips::class)->assertSee('ISS2600001')->call('reverse', 'ISS2600001')->assertSee('is reversed')->assertDontSee('>ISS2600001<', false);
        $this->get(route('stores.assembly-orders'))->assertOk();
    }

    public function test_a_stock_rejection_leaves_stock_and_use_as_is_brings_it_back(): void
    {
        $service = app(LineRejectionService::class);
        $this->refused('remarks', fn () => $service->raise(1, ['source' => 'S', 'lr_date' => '2026-11-05', 'part_number' => self::BODY, 'qty' => 1, 'remarks' => ' '], auth()->user()));
        $this->refused('stock', fn () => $this->lr(101));
        $lr = $this->lr(5);
        $this->assertSame('LR260001', $lr->lr_no);
        $this->assertSame(95.0, $this->balance());

        $this->refused('decision', fn () => $this->decide($lr, ['qty_rework' => 3, 'qty_use_as_is' => 3])); // 6 of 5
        $this->refused('decision', fn () => $this->decide($lr, ['qty_nrdc' => 1])); // no supplier yet
        $this->refused('qa_on', fn () => $service->decide($lr->id, ['qa_on' => '2026-11-04', 'qa_remarks' => 'x'], auth()->user()));
        $this->decide($lr, ['qty_use_as_is' => 2, 'qty_scrap' => 3]);
        $this->assertSame(97.0, $this->balance());
        $this->decide($lr, ['qty_use_as_is' => 1, 'qty_scrap' => 3]); // corrected: only the change moves
        $this->assertSame(96.0, $this->balance());

        $this->refused('scrap', fn () => $service->scrapNote($lr->id, 4, auth()->user()));
        $service->scrapNote($lr->id, 3, auth()->user());
        $this->assertSame(3.0, (float) DB::table('str_stock')->where('part_number', self::BODY)->value('scrap'));
        $this->assertSame(96.0, $this->balance());
        $this->refused('decision', fn () => $this->decide($lr, ['qty_scrap' => 1])); // Stores already scrapped 3
    }

    public function test_an_assembly_rejection_reopens_the_order_line(): void
    {
        $issues = app(IssueService::class);
        $order = $this->order(2);
        DB::table('str_issue_orders')->where('iss_no', $order->iss_no)->update(['iss_date' => '2026-11-02']);
        $line = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->where('part_number', self::BODY)->first();
        $slip = $issues->issue($order->iss_no, ['issue_date' => '2026-11-04', 'issued_to_code' => 'E1'], [$line->id => 2], auth()->user());
        $issueLine = DB::table('str_issue_lines')->where('issue_id', $slip->id)->first();
        $this->assertSame(98.0, $this->balance());
        $raise = fn (float $qty) => app(LineRejectionService::class)->raise(1, ['source' => 'A', 'lr_date' => '2026-11-05', 'issue_line_id' => $issueLine->id, 'qty' => $qty, 'remarks' => 'Crack'], auth()->user());

        $this->refused('qty', fn () => $raise(3));
        $lr = $raise(1);
        $this->assertSame([self::BODY, 'A', $order->iss_no, 50.0], [$lr->part_number, $lr->source, $lr->iss_no, (float) $lr->unit_value]);
        $this->assertSame(98.0, $this->balance()); // the rejected part was out of stock already
        $this->assertSame([1.0, 1.0], [(float) DB::table('str_issue_order_lines')->where('id', $line->id)->value('qty_issued'), (float) DB::table('str_issue_order_lines')->where('id', $line->id)->value('qty_rejected')]);

        // A replacement can be issued, and the rejected piece cannot also be returned
        $issues->issue($order->iss_no, ['issue_date' => '2026-11-06', 'issued_to_code' => 'E1'], [$line->id => 1], auth()->user());
        $this->assertSame(97.0, $this->balance());
        $this->refused("lines.{$issueLine->id}", fn () => $issues->raiseReturn($slip->id, [$issueLine->id => 2], 'Extra', '2026-11-06', auth()->user()));
    }

    public function test_a_return_note_waiting_in_stores_stops_a_rejection(): void
    {
        $issues = app(IssueService::class);
        $order = $this->order(2);
        DB::table('str_issue_orders')->where('iss_no', $order->iss_no)->update(['iss_date' => '2026-11-02']);
        $line = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->where('part_number', self::BODY)->first();
        $slip = $issues->issue($order->iss_no, ['issue_date' => '2026-11-04', 'issued_to_code' => 'E1'], [$line->id => 2], auth()->user());
        $issueLine = DB::table('str_issue_lines')->where('issue_id', $slip->id)->first();
        $issues->raiseReturn($slip->id, [$issueLine->id => 1], 'Extra', '2026-11-06', auth()->user());
        $this->refused('issue_line_id', fn () => app(LineRejectionService::class)->raise(1, ['source' => 'A', 'lr_date' => '2026-11-05', 'issue_line_id' => $issueLine->id, 'qty' => 1, 'remarks' => 'Crack'], auth()->user()));
    }

    public function test_dcs_against_a_rejection_do_not_touch_stock_and_a_return_comes_into_stock(): void
    {
        $lr = $this->lr(5);
        $this->supplierOn($lr);
        $this->decide($lr, ['qty_nrdc' => 2, 'qty_dc_return' => 3]);
        $dcs = app(DcService::class);
        $raise = fn (string $type, float $qty, array $h = []) => $dcs->raise($type, 1, $h + ['dc_date' => '2026-11-06', 'supplier_id' => $this->supplier->id, 'line_rejection_id' => $lr->id], [['qty' => $qty]], auth()->user());

        $this->refused('lines', fn () => $raise('returnable', 4));
        $returnable = $raise('returnable', 3);
        $this->assertSame([$lr->lr_no, 'FCC-DC260001'], [$returnable->line_rejection_no, $returnable->dc_no]);
        $this->refused('debit_note_no', fn () => $raise('non_returnable', 2));
        $nr = $raise('non_returnable', 2, ['debit_note_no' => 'DN1', 'debit_note_date' => '2026-11-06']);
        $this->assertSame(['FCC_DNL260001', 'DN1'], [$nr->dc_no, $nr->debit_note_no]);
        $this->assertSame(95.0, $this->balance());
        $row = DB::table('str_line_rejections')->find($lr->id);
        $this->assertSame([3.0, 2.0], [(float) $row->dc_return_entered, (float) $row->nrdc_entered]);

        $line = DB::table('str_dc_lines')->where('dc_id', $returnable->id)->value('id');
        $ret = $dcs->receiveBack($returnable->id, ['ret_date' => '2026-11-06', 'supplier_dc_no' => 'S1'], [$line => 3], auth()->user());
        $this->assertSame(95.0, $this->balance());
        $dcs->qaReturn($ret->id, '2026-11-06', null, [DB::table('str_dc_return_lines')->where('dc_return_id', $ret->id)->value('id') => ['acc' => 3]], auth()->user());
        $this->assertSame(98.0, $this->balance());
    }

    public function test_a_non_returnable_dc_of_a_grn_keeps_its_number_unless_the_supplier_differs(): void
    {
        $other = new Supplier(['name' => 'Beta', 'address' => 'x', 'city' => 'y']);
        $other->forceFill(['code' => 'B001'])->save();
        $grn = DB::table('str_grns')->insertGetId(['unit' => 1, 'grn_no' => 'GRN2600009', 'grn_date' => '2026-11-01', 'po_no' => 'P1', 'supplier_id' => $this->supplier->id, 'status' => 1]);
        $line = DB::table('str_grn_lines')->insertGetId(['grn_id' => $grn, 'line_no' => 1, 'part_number' => self::BODY, 'qty_received' => 10, 'qty_rejected' => 2, 'unit_value' => 40]);
        $raise = fn (int $supplier) => app(DcService::class)->raise('non_returnable', 1, ['dc_date' => '2026-11-06', 'supplier_id' => $supplier, 'grn_id' => $grn, 'debit_note_no' => 'DN'], [['grn_line_id' => $line, 'qty' => 1]], auth()->user());
        $this->assertSame('FCC_DCN260001', $raise($this->supplier->id)->dc_no);
        $this->assertSame('FCC_DNL260001', $raise($other->id)->dc_no);
    }

    public function test_a_manual_dc_can_come_back_without_touching_stock(): void
    {
        $dcs = app(DcService::class);
        $dc = $dcs->raise('manual', 1, ['dc_date' => '2026-11-06', 'supplier_id' => $this->supplier->id], [['qty' => 2, 'description' => 'Tools']], auth()->user());
        $line = DB::table('str_dc_lines')->where('dc_id', $dc->id)->value('id');
        $dcs->receiveBack($dc->id, ['ret_date' => '2026-11-06', 'supplier_dc_no' => 'S1'], [$line => 2], auth()->user());
        $this->assertSame(2.0, (float) DB::table('str_dc_lines')->where('id', $line)->value('returned_qty'));
        $this->assertSame(100.0, $this->balance());
    }

    public function test_line_rejection_screens_and_dc_form(): void
    {
        Livewire::test(LineRejectionForm::class)->set('raise.part_number', self::BODY)->set('raise.qty', 2)->set('raise.remarks', 'Crack')->call('save')->assertHasNoErrors()->assertRedirect();
        $lr = DB::table('str_line_rejections')->first();
        $this->assertSame(98.0, $this->balance());
        $this->get(route('quality.line-rejections.index'))->assertOk()->assertSee($lr->lr_no);
        $this->get(route('quality.line-rejections.create'))->assertOk();
        $this->get(route('quality.line-rejections.show', $lr->id))->assertOk();

        Livewire::test(LineRejectionForm::class, ['lrId' => $lr->id])->set('purchase.supplier_id', (string) $this->supplier->id)->call('savePurchase')->assertHasNoErrors()
            ->set('decision.qty_dc_return', 2)->set('decision.qa_remarks', 'Back to supplier')->call('saveDecision')->assertHasNoErrors()->assertSee('Quality decision saved');

        Livewire::test(DcForm::class)->assertSee($lr->lr_no)->set('form.line_rejection_id', (string) $lr->id)->assertSet('form.supplier_id', (string) $this->supplier->id)->assertSet('lines.0.qty', 2.0)->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(2.0, (float) DB::table('str_line_rejections')->value('dc_return_entered'));
        $this->assertSame(98.0, $this->balance());
    }

    public function test_a_line_rejection_of_another_unit_is_not_found(): void
    {
        $lr = $this->lr();
        DB::table('str_line_rejections')->where('id', $lr->id)->update(['unit' => 2]);
        $this->get(route('quality.line-rejections.show', $lr->id))->assertNotFound();
    }

    public function test_mrp_counts_recent_returnable_dcs_and_rejections_coming_back(): void
    {
        DB::table('bom_assemblies')->where('bom_no', 'B1')->update(['process_status' => 5, 'planned_delivery' => '2026-12-20', 'planned_by' => 'E1']);
        DB::table('mrp_serials')->where('serial_no', 'S-1')->update(['status' => 5, 'old_status' => 2]);
        $stock = app(StockService::class);
        $stock->post(1, self::BODY, 'adjust', 0, 100, now()->startOfDay(), ['doc_no' => 'OUT']);
        $dc = fn (string $no, string $date) => DB::table('str_dcs')->insertGetId(['unit' => 1, 'dc_no' => $no, 'dc_type' => 'returnable', 'dc_date' => $date, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$dc('OLD', '2023-05-01'), $dc('NEW', '2026-10-01')] as $id) {
            DB::table('str_dc_lines')->insert(['dc_id' => $id, 'sno' => 1, 'part_number' => self::BOLT, 'qty' => 3, 'returned_qty' => 0, 'grn_qty' => 0, 'input_per_output' => 1, 'unit_value' => 1]);
        }
        DB::table('str_line_rejections')->insert(['unit' => 1, 'lr_no' => 'LR1', 'lr_date' => '2026-10-01', 'source' => 'A', 'part_number' => self::BODY, 'qty' => 2, 'qty_scrap' => 1]);

        app(MrpRunner::class)->run(1, 'test');
        $row = fn (string $part) => DB::table('mrp_shortages')->where('part_number', $part)->first();
        $this->assertSame([3.0, 1.0], [(float) $row(self::BOLT)->ordered_qty, (float) $row(self::BOLT)->to_order]); // 4 needed, only the recent DC counts
        $this->assertStringContainsString('NEW', $row(self::BOLT)->references);
        $this->assertSame([1.0, 1.0], [(float) $row(self::BODY)->ordered_qty, (float) $row(self::BODY)->to_order]); // 2 rejected, 1 scrapped
    }

    public function test_a_unit_transfer_leaves_when_raised_and_arrives_when_accepted(): void
    {
        $service = app(UnitTransferService::class);
        $this->refused('to_unit', fn () => $service->raise(1, 1, self::BODY, 1, 'x', auth()->user()));
        $this->refused('remarks', fn () => $service->raise(1, 2, self::BODY, 1, ' ', auth()->user()));
        $this->refused('stock', fn () => $service->raise(1, 2, self::BODY, 101, 'x', auth()->user()));

        $t = $service->raise(1, 2, self::BODY, 10, 'For unit 2', auth()->user());
        $this->assertSame('IUT260001', $t->transfer_no);
        $this->assertSame([90.0, 0.0], [$this->balance(), $this->balance(self::BODY, 2)]);
        $service->decide($t->id, true, auth()->user());
        $this->assertSame([90.0, 10.0], [$this->balance(), $this->balance(self::BODY, 2)]);
        $this->assertSame(50.0, (float) DB::table('str_stock')->where('unit', 2)->value('unit_value'));
        $this->refused('transfer', fn () => $service->decide($t->id, false, auth()->user()));

        $back = $service->raise(1, 2, self::BODY, 5, 'Wrong part', auth()->user());
        $service->decide($back->id, false, auth()->user());
        $this->assertSame([90.0, 10.0], [$this->balance(), $this->balance(self::BODY, 2)]);
    }

    public function test_only_the_receiving_unit_decides_a_transfer(): void
    {
        $t = app(UnitTransferService::class)->raise(1, 2, self::BODY, 1, 'x', auth()->user());
        Livewire::test(UnitTransfers::class)->assertSee($t->transfer_no)->call('decide', $t->id, true)->assertStatus(404);
        $this->get(route('stores.unit-transfers'))->assertOk();
    }
}

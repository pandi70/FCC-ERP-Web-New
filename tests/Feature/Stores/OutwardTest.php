<?php

namespace Tests\Feature\Stores;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Models\LookupValue;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\PurchaseOrderService;
use Modules\Stores\Livewire\DcForm;
use Modules\Stores\Livewire\DcView;
use Modules\Stores\Livewire\EndBits;
use Modules\Stores\Livewire\IssueSlips;
use Modules\Stores\Livewire\ReturnNotes;
use Modules\Stores\Services\DcService;
use Modules\Stores\Services\GrnService;
use Modules\Stores\Services\IssueService;
use Modules\Stores\Services\StockDocService;
use Modules\Stores\Services\StockService;
use Tests\TestCase;

class OutwardTest extends TestCase
{
    use RefreshDatabase;

    private const BAR = '1001001-M01001';

    private const NIPPLE = '1001001-M01002';

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-06 10:00:00');
        LookupValue::create(['list' => 'currency', 'legacy_id' => 1, 'name' => 'Indian Rupee', 'meta' => ['code' => 'INR']]);
        foreach ([self::BAR => 'Bar 1in', self::NIPPLE => 'Nipple 1in'] as $part => $name) {
            DB::table('bom_part_numbers')->insert(['part_number' => $part, 'description' => $name, 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('str_settings')->insert(['unit' => 1, 'open_month' => '2026-11-01']);
        $this->loginAs($this->userWith(...[...array_keys(config('fcc_permissions.purchase')), ...array_keys(config('fcc_permissions.stores'))]));
        $this->supplier = new Supplier(['name' => 'Alpha Machining', 'address' => 'SIDCO', 'city' => 'Chennai', 'cgst' => 9, 'sgst' => 9]);
        $this->supplier->forceFill(['code' => 'A001'])->save();
        $this->stock()->post(1, self::BAR, 'adjust', 100, 0, now()->startOfDay(), ['doc_no' => 'OPEN', 'unit_value' => 50]);
    }

    private function stock(): StockService
    {
        return app(StockService::class);
    }

    private function balance(string $part = self::BAR): float
    {
        return $this->stock()->balance(1, $part);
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

    private function order(float $required = 10): object
    {
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'qty' => 1, 'hold_status' => 'R', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => 'ISS2600001', 'order_no' => '260001EX', 'serial_no' => 'S-1', 'iss_date' => '2026-11-02', 'system_generated' => true, 'kit_by_code' => 'E0', 'kit_on' => '2026-11-02', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('str_issue_order_lines')->insertGetId(['iss_no' => 'ISS2600001', 'sno' => 1, 'part_number' => self::BAR, 'qty_required' => $required]);

        return DB::table('str_issue_order_lines')->find($id);
    }

    private function issue(int $lineId, float $qty): object
    {
        return app(IssueService::class)->issue('ISS2600001', ['issue_date' => '2026-11-05', 'issued_to_code' => 'E1'], [$lineId => $qty], auth()->user());
    }

    private function dc(string $type, array $lines, array $header = []): object
    {
        return app(DcService::class)->raise($type, 1, $header + ['dc_date' => '2026-11-05', 'supplier_id' => $this->supplier->id], $lines, auth()->user());
    }

    private function subcontractPo(float $qty = 10): PurchaseOrder
    {
        $service = app(PurchaseOrderService::class);

        return $service->approve($service->place(['po_date' => '2026-11-02', 'po_type' => 2, 'po_for' => 'components', 'supplier_id' => $this->supplier->id, 'quote_ref' => 'Q1', 'currency_id' => 1,
            'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'ship_company' => 'FCC', 'ship_address1' => 'K22', 'ship_address2' => 'SIPCOT', 'ship_city' => 'Chennai',
            'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India'],
            [['part_number' => self::NIPPLE, 'qty' => $qty, 'unit_value' => 100, 'due_date' => '2026-12-05']], [], auth()->user(), 1), auth()->user());
    }

    private function grn(PurchaseOrder $po, float $qty): void
    {
        app(GrnService::class)->receive($po->fresh(), ['grn_date' => '2026-11-06', 'invoice_no' => 'INV-'.$qty, 'invoice_date' => '2026-11-06', 'gate_no' => 'G1', 'gate_date' => '2026-11-06'], [['line_no' => 1, 'qty' => $qty]], auth()->user());
    }

    public function test_an_issue_takes_stock_and_a_return_brings_it_back_only_when_accepted(): void
    {
        $line = $this->order();
        $this->refused("lines.{$line->id}", fn () => $this->issue($line->id, 11));

        $slip = $this->issue($line->id, 4);
        $this->assertSame('IssQ2600001', $slip->issue_no);
        $this->assertSame(96.0, $this->balance());
        $this->assertSame(4.0, (float) DB::table('str_issue_order_lines')->where('id', $line->id)->value('qty_issued'));
        $this->assertSame(0.0, (float) DB::table('mrp_serials')->where('serial_no', 'S-1')->value('issued_qty'));

        $issueLine = DB::table('str_issue_lines')->where('issue_id', $slip->id)->first();
        $this->assertSame(50.0, (float) $issueLine->unit_value);
        $service = app(IssueService::class);
        $this->refused('reason', fn () => $service->raiseReturn($slip->id, [$issueLine->id => 1], ' ', '2026-11-06', auth()->user()));
        $note = $service->raiseReturn($slip->id, [$issueLine->id => 3], 'Wrong size', '2026-11-06', auth()->user());
        $this->assertSame('RET260001', $note->ret_no);
        $this->assertSame(96.0, $this->balance());
        $this->refused("lines.{$issueLine->id}", fn () => $service->raiseReturn($slip->id, [$issueLine->id => 2], 'Again', '2026-11-06', auth()->user())); // 3 of 4 already on a note

        $service->acceptReturn($note->id, auth()->user());
        $this->assertSame(99.0, $this->balance());
        $this->assertSame(1.0, (float) DB::table('str_issue_order_lines')->where('id', $line->id)->value('qty_issued'));
        $this->refused('return', fn () => $service->acceptReturn($note->id, auth()->user()));
    }

    public function test_a_fully_issued_serial_leaves_mrp(): void
    {
        $line = $this->order(10);
        $this->issue($line->id, 10);
        $this->assertSame(1.0, (float) DB::table('mrp_serials')->where('serial_no', 'S-1')->value('issued_qty'));
    }

    public function test_an_issue_cannot_go_below_stock_or_into_a_closed_month(): void
    {
        $line = $this->order(500);
        $this->refused('stock', fn () => $this->issue($line->id, 101));
        $this->assertSame(100.0, $this->balance());
        $this->assertSame(0, DB::table('str_issues')->count());
        $this->refused('issue_date', fn () => app(IssueService::class)->issue('ISS2600001', ['issue_date' => '2026-10-30', 'issued_to_code' => 'E1'], [$line->id => 1], auth()->user()));
    }

    public function test_returnable_dc_goes_out_and_comes_back_once_per_supplier_dc(): void
    {
        $dc = $this->dc('returnable', [['part_number' => self::BAR, 'qty' => 10]], ['cgst' => 9]);
        $this->assertSame('FCC-DC260001', $dc->dc_no);
        $this->assertSame(90.0, $this->balance());
        $this->assertSame(500.0, (float) $dc->taxable_value); // unit value falls back to the stock rate

        $service = app(DcService::class);
        $line = DB::table('str_dc_lines')->where('dc_id', $dc->id)->first();
        $back = fn (string $no, float $qty, string $date = '2026-11-06') => $service->receiveBack($dc->id, ['ret_date' => $date, 'supplier_dc_no' => $no], [$line->id => $qty], auth()->user());
        $this->refused("lines.{$line->id}", fn () => $back('S1', 11));
        $this->refused('ret_date', fn () => $back('S1', 1, '2026-11-04'));
        $ret = $back('S1', 6);
        $this->assertSame('MDC_RET260001', $ret->ret_no);
        $this->assertSame(90.0, $this->balance()); // waits for Quality
        $dcs = DB::table('str_dc_return_lines')->where('dc_return_id', $ret->id)->value('id');
        $service->qaReturn($ret->id, '2026-11-06', null, [$dcs => ['acc' => 6]], auth()->user());
        $this->assertSame(96.0, $this->balance());
        $this->refused('supplier_dc_no', fn () => $back('S1', 1));
        $this->refused("lines.{$line->id}", fn () => $back('S2', 5));
    }

    public function test_subcontract_grn_is_limited_by_what_was_sent(): void
    {
        $po = $this->subcontractPo(10);
        $this->refused('lines.1.qty', fn () => $this->grn($po, 1)); // nothing sent yet

        $send = fn (float $qty) => $this->dc('subcontract', [['po_line_no' => 1, 'part_number' => self::BAR, 'qty' => $qty, 'input_per_output' => 2]], ['order_id' => $po->id]);
        $this->refused('lines', fn () => $send(21));
        $this->assertSame(100.0, $this->balance());
        $dc = $send(12);
        $this->assertSame('DC260001', $dc->dc_no);
        $this->assertSame(88.0, $this->balance());
        $service = app(DcService::class);
        $this->assertSame(6.0, $service->receivable($po->base_no, 1));

        $this->refused('lines.1.qty', fn () => $this->grn($po, 7));
        $this->grn($po, 4);
        $line = DB::table('str_dc_lines')->where('dc_id', $dc->id)->first();
        $this->assertSame([4.0, self::NIPPLE], [(float) $line->grn_qty, $line->output_part]);
        $this->assertSame(2.0, $service->receivable($po->base_no, 1));

        // 8 of the 12 sent became 4 finished parts, so only 4 can come back unused
        $back = fn (float $qty, string $no) => $service->receiveBack($dc->id, ['ret_date' => '2026-11-06', 'supplier_dc_no' => $no, 'reason' => 'Excess'], [$line->id => $qty], auth()->user());
        $this->refused("lines.{$line->id}", fn () => $back(5, 'S1'));
        $this->assertSame('Ret_DC260001', $back(4, 'S2')->ret_no);
        $this->assertSame(92.0, $this->balance());
        $this->assertSame(0.0, $service->receivable($po->base_no, 1));
    }

    public function test_subcontract_dc_needs_a_reason_to_return_and_counts_earlier_dcs_of_an_amended_po(): void
    {
        $po = $this->subcontractPo(10);
        $dc = $this->dc('subcontract', [['po_line_no' => 1, 'part_number' => self::BAR, 'qty' => 8]], ['order_id' => $po->id]);
        $line = DB::table('str_dc_lines')->where('dc_id', $dc->id)->first();
        $this->refused('reason', fn () => app(DcService::class)->receiveBack($dc->id, ['ret_date' => '2026-11-06', 'supplier_dc_no' => 'S1'], [$line->id => 1], auth()->user()));

        DB::table('str_dcs')->where('id', $dc->id)->update(['po_no' => $po->base_no.'R0']); // raised on an earlier revision of the PO
        $this->refused('lines', fn () => $this->dc('subcontract', [['po_line_no' => 1, 'part_number' => self::BAR, 'qty' => 3]], ['order_id' => $po->id]));
    }

    public function test_rework_and_non_returnable_dcs_carry_refused_goods_without_touching_stock(): void
    {
        $grn = DB::table('str_grns')->insertGetId(['unit' => 1, 'grn_no' => 'GRN2600009', 'grn_date' => '2026-11-01', 'po_no' => 'P1', 'supplier_id' => $this->supplier->id, 'status' => 1]);
        $line = DB::table('str_grn_lines')->insertGetId(['grn_id' => $grn, 'line_no' => 1, 'part_number' => self::BAR, 'qty_received' => 10, 'qty_rework' => 3, 'qty_rejected' => 2, 'unit_value' => 40]);
        $other = DB::table('str_grns')->insertGetId(['unit' => 1, 'grn_no' => 'GRN2600010', 'grn_date' => '2026-11-01', 'po_no' => 'P1', 'supplier_id' => $this->supplier->id, 'status' => 1]);

        $this->refused('lines', fn () => $this->dc('rework', [['grn_line_id' => $line, 'qty' => 4]], ['grn_id' => $grn]));
        $this->refused('lines', fn () => $this->dc('rework', [['grn_line_id' => $line, 'qty' => 1]], ['grn_id' => $other])); // line of another GRN
        $rework = $this->dc('rework', [['grn_line_id' => $line, 'qty' => 3]], ['grn_id' => $grn]);
        $this->assertSame([40.0, self::BAR], [(float) DB::table('str_dc_lines')->where('dc_id', $rework->id)->value('unit_value'), DB::table('str_dc_lines')->where('dc_id', $rework->id)->value('part_number')]);
        $nr = $this->dc('non_returnable', [['grn_line_id' => $line, 'qty' => 2]], ['grn_id' => $grn, 'debit_note_no' => 'DN1']);
        $this->assertSame('FCC_DCN260001', $nr->dc_no);
        $this->assertSame([3.0, 2.0], [(float) DB::table('str_grn_lines')->where('id', $line)->value('rework_dc_qty'), (float) DB::table('str_grn_lines')->where('id', $line)->value('nrdc_dc_qty')]);
        $this->assertSame(100.0, $this->balance());

        $nrLine = DB::table('str_dc_lines')->where('dc_id', $nr->id)->value('id');
        $this->refused('dc', fn () => app(DcService::class)->receiveBack($nr->id, ['ret_date' => '2026-11-06', 'supplier_dc_no' => 'S1'], [$nrLine => 1], auth()->user()));
    }

    public function test_manual_dc_is_free_text_and_moves_nothing(): void
    {
        $this->refused('lines', fn () => $this->dc('manual', [['qty' => 1, 'description' => ' ']]));
        $dc = $this->dc('manual', [['qty' => 2, 'description' => 'Sample tools', 'unit_value' => 10]]);
        $this->assertSame('DCM260001', $dc->dc_no);
        $this->assertSame(100.0, $this->balance());
    }

    public function test_inventory_accuracy_sets_stock_to_the_count(): void
    {
        $docs = app(StockDocService::class);
        $this->refused('remarks', fn () => $docs->adjust(1, self::BAR, 90, ' ', auth()->user()));
        $this->refused('counted', fn () => $docs->adjust(1, self::BAR, 100, 'Count', auth()->user()));
        $this->refused('part_number', fn () => $docs->adjust(1, 'NOPE', 1, 'Count', auth()->user()));
        $less = $docs->adjust(1, self::BAR, 90, 'Count', auth()->user());
        $this->assertSame(['PH2600001', 10.0, 0.0], [$less->adj_no, (float) $less->qty_out, (float) $less->qty_in]);
        $this->assertSame(90.0, $this->balance());
        $this->assertSame(5.0, (float) $docs->adjust(1, self::BAR, 95, 'Recount', auth()->user())->qty_in);
    }

    public function test_part_change_moves_stock_only_when_implemented(): void
    {
        $docs = app(StockDocService::class);
        $raise = fn (string $to, float $from, float $qty) => $docs->raiseChange(1, self::BAR, $to, $from, $qty, 'Machined', auth()->user());
        $this->refused('to_part', fn () => $raise(self::BAR, 1, 1));
        $this->refused('to_qty', fn () => $raise(self::NIPPLE, 1, 2));
        $this->refused('from_qty', fn () => $raise(self::NIPPLE, 101, 1));

        $change = $raise(self::NIPPLE, 10, 5);
        $this->assertSame('CHG260001', $change->chg_no);
        $this->assertSame(100.0, $this->balance());
        $docs->implementChange($change->id, auth()->user());
        $this->assertSame([90.0, 5.0], [$this->balance(), $this->balance(self::NIPPLE)]);
        $this->assertSame(100.0, (float) DB::table('str_stock')->where('part_number', self::NIPPLE)->value('unit_value')); // same money in fewer pieces
        $this->refused('change', fn () => $docs->implementChange($change->id, auth()->user()));
    }

    public function test_end_bits_leave_stock_only_when_approved(): void
    {
        $docs = app(StockDocService::class);
        $this->refused('qty', fn () => $docs->raiseEndBit(1, self::BAR, 101, '', auth()->user()));
        $bit = $docs->raiseEndBit(1, self::BAR, 2, 'Short lengths', auth()->user());
        $rejected = $docs->raiseEndBit(1, self::BAR, 1, '', auth()->user());
        $this->assertSame(100.0, $this->balance());
        $docs->decideEndBit($bit->id, true, auth()->user());
        $docs->decideEndBit($rejected->id, false, auth()->user());
        $this->assertSame(98.0, $this->balance());
        $this->assertSame(2.0, (float) DB::table('str_stock')->where('part_number', self::BAR)->value('scrap'));
        $this->refused('end_bit', fn () => $docs->decideEndBit($bit->id, false, auth()->user()));
    }

    public function test_every_outward_screen_opens(): void
    {
        $dc = $this->dc('returnable', [['part_number' => self::BAR, 'qty' => 1]]);
        foreach (['stores.issues', 'stores.returns', 'stores.dcs.index', 'stores.dcs.create', 'stores.accuracy', 'stores.part-changes', 'stores.end-bits'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('stores.dcs.show', $dc->id))->assertOk()->assertSee($dc->dc_no);
        $this->get(route('stores.dcs.print', $dc->id))->assertOk()->assertSee('Returnable Delivery Challan');
    }

    public function test_a_dc_of_another_unit_is_not_found(): void
    {
        $dc = $this->dc('returnable', [['part_number' => self::BAR, 'qty' => 1]]);
        DB::table('str_dcs')->where('id', $dc->id)->update(['unit' => 2]);
        $this->get(route('stores.dcs.show', $dc->id))->assertNotFound();
        $this->get(route('stores.dcs.print', $dc->id))->assertNotFound();
    }

    public function test_approvals_stay_inside_the_unit(): void
    {
        $id = DB::table('str_end_bits')->insertGetId(['unit' => 2, 'eb_no' => 'EB260009', 'part_number' => self::BAR, 'qty' => 1, 'raised_by_code' => 'E1']);
        Livewire::test(EndBits::class)->call('decide', $id, true)->assertStatus(404);
        $this->assertSame(0, (int) DB::table('str_end_bits')->where('id', $id)->value('status'));
    }

    public function test_issue_slip_screen_saves_a_slip(): void
    {
        $line = $this->order();
        DB::table('employees')->insert(['empcode' => 'E1', 'name' => 'Assembler', 'resigned' => false, 'created_at' => now(), 'updated_at' => now()]);
        Livewire::test(IssueSlips::class)->assertSee('ISS2600001')->call('open', 'ISS2600001')->assertSee(self::BAR)
            ->call('save')->assertHasErrors('form.issued_to_code')
            ->set('form.issued_to_code', 'E1')->call('issueAll')->assertSet("qty.{$line->id}", 10.0)->call('save')->assertHasNoErrors()->assertSee('IssQ2600001');
        $this->assertSame(90.0, $this->balance());
    }

    public function test_return_note_screen_finds_the_slip_and_stores_accepts(): void
    {
        $slip = $this->issue($this->order()->id, 4);
        $line = DB::table('str_issue_lines')->where('issue_id', $slip->id)->value('id');
        Livewire::test(ReturnNotes::class)->set('issueNo', 'NOPE')->call('save')->assertHasErrors('issueNo')
            ->set('issueNo', $slip->issue_no)->assertSee(self::BAR)->set('reason', 'Wrong size')->set("qty.{$line}", 2)->call('save')->assertSee('RET260001')
            ->call('accept', DB::table('str_return_notes')->value('id'))->assertSee('Accepted');
        $this->assertSame(98.0, $this->balance());
    }

    public function test_dc_screens_raise_a_challan_and_reconcile_it(): void
    {
        Livewire::test(DcForm::class)->set('form.supplier_id', (string) $this->supplier->id)->set('lines.0.part_number', self::BAR)->set('lines.0.qty', 5)->call('save')->assertHasNoErrors()->assertRedirect();
        $dc = DB::table('str_dcs')->first();
        $this->assertSame(95.0, $this->balance());
        $line = DB::table('str_dc_lines')->where('dc_id', $dc->id)->value('id');
        Livewire::test(DcView::class, ['dcId' => $dc->id])->set('form.supplier_dc_no', 'S1')->set("qty.{$line}", 5)->call('receive')->assertHasNoErrors()->assertSee('MDC_RET260001')->set('eway', '123')->call('saveEway');
        $this->assertSame(95.0, $this->balance()); // waits for Quality
        $this->assertSame('123', DB::table('str_dcs')->where('id', $dc->id)->value('eway_bill_no'));
    }

    public function test_dc_form_offers_the_po_lines_with_their_raw_material(): void
    {
        DB::table('bom_tree_items')->insert(['tree_no' => 'T1', 'parent_part_number' => self::NIPPLE, 'child_part_number' => self::BAR, 'qty' => 2, 'part_type' => 'P', 'order_by' => 1, 'lead_days' => 0]);
        $po = $this->subcontractPo(10);
        Livewire::test(DcForm::class)->set('type', 'subcontract')->set('form.supplier_id', (string) $this->supplier->id)->assertSee($po->po_no)->set('form.order_id', (string) $po->id)
            ->assertSet('lines.0.part_number', self::BAR)->assertSet('lines.0.input_per_output', 2.0)->set('lines.0.qty', 4)->call('save')->assertHasNoErrors();
        $this->assertSame(2.0, app(DcService::class)->receivable($po->base_no, 1));
    }

    public function test_a_second_import_keeps_slips_raised_in_the_new_system(): void
    {
        $slip = $this->issue($this->order()->id, 4);
        $dir = sys_get_temp_dir().'/fcc-outward-'.uniqid();
        mkdir($dir);
        foreach (['IssIssMaster', 'ISSIssDetails', 'RETMaster', 'M_DCMaster', 'DCMaster', 'RWDcMaster', 'Manualdcmaster', 'M_DCPartDetails', 'DCPartDetails', 'RWDcPartDetails', 'Manualdcdetails', 'M_DC_RetMaster', 'RetDcMaster', 'ChangePartNum', 'StockAccuracy', 'LineRej', 'RETPartDetails', 'M_DC_RetPartDetails', 'RetDcPartDetails', 'Manualretdcmaster', 'manualretdcdetails', 'FGtocomponentsmaster', 'FGtocomponentsdetail'] as $file) {
            file_put_contents("{$dir}/{$file}.csv", "\"x\"\n");
        }
        file_put_contents("{$dir}/IssIssMaster.csv", "\"IssIssueNum\",\"IssNum\",\"IssSerialNo\",\"IssIssueDate\",\"IssToEmpcode\",\"IssByEmpcode\",\"IssToRemarks\"\n\"IssQ2300001\",\"ISS230001\",\"S-9\",\"2023-05-01\",\"E1\",\"E2\",\"\"\n");
        file_put_contents("{$dir}/ISSIssDetails.csv", "\"IssIssueNum\",\"IssSno\",\"PartNum\",\"QtyIss\",\"UnitValue\"\n\"IssQ2300001\",\"1\",\"".self::BAR."\",\"2\",\"10\"\n");

        foreach ([1, 2] as $run) {
            Artisan::call('stores:import-old-outward', ['folder' => $dir]);
        }
        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);

        $this->assertSame(1, DB::table('str_issue_lines')->where('issue_id', $slip->id)->count());
        $this->assertSame(1, DB::table('str_issue_lines as l')->join('str_issues as i', 'i.id', '=', 'l.issue_id')->where('i.issue_no', 'IssQ2300001')->count());
    }
}

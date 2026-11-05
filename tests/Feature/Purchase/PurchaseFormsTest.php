<?php

namespace Tests\Feature\Purchase;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Models\LookupValue;
use Modules\Purchase\Livewire\AdvancePayments;
use Modules\Purchase\Livewire\Evaluations;
use Modules\Purchase\Livewire\Expediting;
use Modules\Purchase\Livewire\FailureAnalyses;
use Modules\Purchase\Livewire\LeadTimes;
use Modules\Purchase\Livewire\OrderForm;
use Modules\Purchase\Livewire\PartGroupAssignment;
use Modules\Purchase\Livewire\PurchaseMasters;
use Modules\Purchase\Livewire\ResourceMaps;
use Modules\Purchase\Livewire\Rfqs;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\PurchaseOrderService;
use Tests\TestCase;

/** The other desktop Purchase forms: masters, part groups, expediting, evaluation, MOQ, resource map, advance, RFQ, failure analysis. */
class PurchaseFormsTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        LookupValue::create(['list' => 'currency', 'legacy_id' => 1, 'name' => 'Indian Rupee', 'meta' => ['code' => 'INR']]);
        foreach (['1001001-M01001' => 'Body casting 1in', '1002001-M03001' => 'Plug 1in'] as $pn => $desc) {
            DB::table('bom_part_numbers')->insert(['part_number' => $pn, 'description' => $desc, 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([['1001001', 'P', 'Body casting'], ['R2500000465', 'R', 'MS scrap']] as [$code, $kind, $desc]) {
            DB::table('bom_part_codes')->insert(['part_code' => $code, 'kind' => $kind, 'description' => $desc, 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('pur_part_groups')->insert([['code' => '0', 'description' => 'Body/Bonnet', 'created_at' => now(), 'updated_at' => now()]]);
        DB::table('pur_part_sub_groups')->insert([['group_code' => '0', 'code' => '1', 'description' => 'Sand castings', 'created_at' => now(), 'updated_at' => now()]]);
        DB::table('pur_assessment_methods')->insert([
            ['code' => 1, 'description' => 'Onsite', 'assessment_type' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 2, 'description' => 'First Article / Sample Order', 'assessment_type' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 4, 'description' => 'Onsite', 'assessment_type' => 2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('pur_amend_reasons')->insert(['code' => 22, 'description' => 'Qty change', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pur_fail_reasons')->insert(['code' => 1, 'description' => 'Project Delay', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $user = $this->userWith(...array_keys(config('fcc_permissions.purchase')));
        $user->forceFill(['empcode' => 'EMP0005'])->save();
        $this->loginAs($user);

        $this->supplier = new Supplier(['name' => 'Alpha Castings', 'address' => 'SIDCO', 'city' => 'Chennai', 'cgst' => 9, 'sgst' => 9]);
        $this->supplier->forceFill(['code' => 'A001'])->save();
    }

    private function approvedPo(): PurchaseOrder
    {
        $service = app(PurchaseOrderService::class);
        $po = $service->place(['po_date' => '2026-11-05', 'po_type' => 0, 'po_for' => 'components', 'supplier_id' => $this->supplier->id, 'quote_ref' => 'Q1', 'currency_id' => 1,
            'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'ship_company' => 'FCC', 'ship_address1' => 'F-96', 'ship_address2' => 'SIPCOT', 'ship_city' => 'Chennai',
            'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India'],
            [['part_number' => '1001001-M01001', 'qty' => 4, 'unit_value' => 2500, 'due_date' => '2026-12-05'], ['part_number' => '1002001-M03001', 'qty' => 2, 'unit_value' => 800, 'due_date' => '2026-12-20']],
            [], auth()->user(), 1);

        return $service->approve($po, auth()->user());
    }

    public function test_po_lines_search_and_check_parts_by_po_for(): void
    {
        DB::table('bom_part_numbers')->where('part_number', '1001001-M01001')->update(['part_code' => '1001001']);
        DB::table('bom_part_numbers')->insert(['part_number' => 'R2500000465-000', 'part_code' => 'R2500000465', 'description' => 'MS scrap pattern', 'uom' => 'Each',
            'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bom_part_codes')->insert(['part_code' => 'A1000000003', 'kind' => 'C', 'description' => 'Customer gland', 'approval_status' => 'approved',
            'extra' => json_encode(['PartCodeMaster' => ['partsupplied' => '1']]), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bom_part_numbers')->insert(['part_number' => 'A1000000003-000', 'part_code' => 'A1000000003', 'description' => 'Customer gland', 'uom' => 'Each',
            'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);

        $form = Livewire::test(OrderForm::class);
        $this->assertSame(['1001001-M01001'], array_column($form->instance()->searchParts('1001', 'number'), 'value'));
        $this->assertSame(['1001001-M01001'], array_column($form->instance()->searchParts('body casting', 'description'), 'value'));
        $this->assertSame([], $form->instance()->searchParts('R25', 'number'));                    // resources are not components
        $this->assertSame([], $form->instance()->searchParts('A10', 'number'));                    // customer-supplied parts neither
        $form->set('form.po_for', 'resources');
        $this->assertSame(['R2500000465-000'], array_column($form->instance()->searchParts('scrap', 'description'), 'value'));
        $form->set('form.po_for', 'csp');
        $this->assertSame(['A1000000003-000'], array_column($form->instance()->searchParts('gland', 'description'), 'value'));

        // Saving a resource part on a Components PO is refused, like the desktop
        Livewire::test(OrderForm::class)->set('form.supplier_id', (string) $this->supplier->id)->set('form.quote_ref', 'Q1')->set('form.currency_id', '1')
            ->set('lines.0.part_number', 'R2500000465-000')->set('lines.0.qty', 1)->set('lines.0.unit_value', 100)->set('lines.0.due_date', '2026-12-01')
            ->call('save')->assertHasErrors('lines.0.part_number')
            ->set('form.po_for', 'resources')->call('save')->assertHasNoErrors('lines.0.part_number');
    }

    public function test_nature_of_purchase_list_follows_po_type_and_po_for(): void
    {
        foreach ([['19', 'Raw material', ['inventory']], ['21', 'Consumables', ['miscellaneous']], ['22', 'Sub-contract charges', ['subcontract']]] as [$code, $desc, $kinds]) {
            DB::table('pur_natures')->insert(['code' => $code, 'description' => $desc, 'po_kinds' => json_encode($kinds), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->assertSame(['19' => 'Raw material'], OrderForm::natures(0, 'components'));
        $this->assertSame(['21' => 'Consumables'], OrderForm::natures(0, 'resources'));      // Supplier PO for resources: miscellaneous
        $this->assertSame(['22' => 'Sub-contract charges'], OrderForm::natures(2, 'components'));

        Livewire::test(OrderForm::class)->assertSee('Raw material')->assertDontSee('Consumables')
            ->set('form.nature_of_purchase', '19')
            ->set('form.po_for', 'resources')->assertSet('form.nature_of_purchase', '')   // not allowed any more: cleared
            ->assertSee('Consumables')
            ->set('form.nature_of_purchase', '19')->call('save')->assertHasErrors('form.nature_of_purchase');
    }

    public function test_master_tables_keep_codes_unique(): void
    {
        Livewire::test(PurchaseMasters::class)->call('create')->set('form.code', '0')->set('form.description', 'Again')->call('save')->assertHasErrors('form.code');
        Livewire::test(PurchaseMasters::class)->call('create')->set('form.code', '2')->set('form.description', 'Fasteners')->set('form.critical_part', true)->call('save')->assertHasNoErrors();
        $this->assertTrue((bool) DB::table('pur_part_groups')->where('code', '2')->value('critical_part'));

        // Sub group codes repeat across groups but not within one
        Livewire::test(PurchaseMasters::class)->set('master', 'part-sub-groups')->call('create')->set('form.group_code', '0')->set('form.code', '1')->set('form.description', 'x')
            ->call('save')->assertHasErrors('form.group_code');
        Livewire::test(PurchaseMasters::class)->set('master', 'part-sub-groups')->call('create')->set('form.group_code', '2')->set('form.code', '1')->set('form.description', 'Bolts')
            ->call('save')->assertHasNoErrors();

        Livewire::test(PurchaseMasters::class)->set('master', 'natures')->call('create')->set('form.code', '01')->set('form.description', 'Building')
            ->set('form.po_kinds', ['inventory', 'miscellaneous'])->call('save')->assertHasNoErrors();
        $this->assertSame(['inventory', 'miscellaneous'], json_decode(DB::table('pur_natures')->value('po_kinds'), true));
    }

    public function test_part_group_assignment_for_suppliers_and_part_codes(): void
    {
        Livewire::test(PartGroupAssignment::class)->set('supplierId', (string) $this->supplier->id)->set('group', '0')->set('subGroup', '1')->call('addGroup')
            ->assertHasNoErrors()->assertSee('Alpha Castings');
        $this->assertSame(1, DB::table('pur_supplier_groups')->where('supplier_id', $this->supplier->id)->count());

        $id = DB::table('bom_part_codes')->where('part_code', '1001001')->value('id');
        Livewire::test(PartGroupAssignment::class)->set('tab', 'parts')->set("parts.{$id}.group", '0')->set("parts.{$id}.sub", '1')->call('saveParts');
        $this->assertSame(['0', '1'], array_values((array) DB::table('pur_part_code_groups')->where('part_code', '1001001')->first(['group_code', 'sub_group_code'])));
    }

    public function test_supplier_oa_and_delivery_date_keep_history(): void
    {
        $po = $this->approvedPo();
        $line = $po->lines->first();

        Livewire::test(Expediting::class)->assertSee($po->po_no)->set('show', 'oa_pending')->assertSee($po->po_no)
            ->call('edit', $line->id)->set('form.oa_date', now()->addDay()->toDateString())->call('save')->assertHasErrors('form.oa_date');
        Livewire::test(Expediting::class)->call('edit', $line->id)->set('form.oa_no', 'OA-77')->set('form.oa_date', now()->toDateString())
            ->set('form.supplier_date', '2026-12-10')->set('form.critical', true)->set('allLines', true)->call('save')->assertHasNoErrors();
        Livewire::test(Expediting::class)->call('edit', $line->id)->set('form.supplier_date', '2026-12-18')->set('form.delay_reason', 'Casting rejection')->call('save');

        $line->refresh();
        $this->assertSame(['OA-77', '2026-12-18', 'Casting rejection', true, 'EMP0005'], [$line->oa_no, $line->supplier_date->format('Y-m-d'), $line->delay_reason, $line->critical, $line->date_entered_by]);
        $this->assertSame('2026-12-10', $line->supplier_date_history[0]['date']);
        $this->assertSame('OA-77', $po->lines()->where('line_no', 2)->value('oa_no'));       // "All S.No"

        // Once goods are received the delivery date stays
        $line->forceFill(['received_qty' => 1])->save();
        Livewire::test(Expediting::class)->call('edit', $line->id)->set('form.supplier_date', '2027-01-05')->call('save')->assertSee('GRN raised');
        $this->assertSame('2026-12-18', $line->fresh()->supplier_date->format('Y-m-d'));
    }

    public function test_supplier_evaluation_rules(): void
    {
        $base = fn () => Livewire::test(Evaluations::class)->call('create')->set('form.supplier_id', (string) $this->supplier->id)
            ->set('scopes.0.group_code', '0')->set('scopes.0.sub_group_code', '1');

        $base()->set('form.assessment_type', '2')->set('form.method_requested', '4')->call('save')->assertHasErrors('form.assessment_type'); // initial first
        $base()->set('form.method_requested', '2')->call('save')->assertHasErrors('form.po_no');                                            // first article needs a PO
        $base()->set('form.method_requested', '1')->set('form.request_date', '2026-11-05')->call('save')->assertHasNoErrors()->assertSee('SE2600001');
        $base()->set('form.method_requested', '1')->call('save')->assertHasErrors('form.assessment_type');                                  // one initial only

        $id = DB::table('pur_evaluations')->value('id');
        Livewire::test(Evaluations::class)->call('edit', $id)->set('form.status', '1')->set('scopes.0.status', '1')->set('form.next_date', '2027-11-05')
            ->call('addPoint')->set('points.0.criteria', '1')->set('points.0.total_points', '100')->set('points.0.actual_points', '82')->call('save')->assertHasNoErrors();
        $e = DB::table('pur_evaluations')->find($id);
        $this->assertSame([1, '2027-11-05'], [(int) $e->status, $e->next_date]);
        $this->assertSame(82, (int) DB::table('pur_evaluation_points')->where('evaluation_id', $id)->value('actual_points'));

        // The QC section is read-only for purchase-only users
        $this->loginAs($this->userWith('purchase.suppliers.view', 'purchase.evaluation.purchase'));
        Livewire::test(Evaluations::class)->call('edit', $id)->set('form.status', '2')->set('form.remarks', 'Revisit')->call('save')->assertHasNoErrors();
        $this->assertSame([1, 'Revisit'], [(int) DB::table('pur_evaluations')->find($id)->status, DB::table('pur_evaluations')->find($id)->remarks]);
    }

    public function test_lead_times_and_resource_part_mapping(): void
    {
        Livewire::test(LeadTimes::class)->call('create')->set('form.part_number', 'NOPE')->call('save')->assertHasErrors('form.part_number');
        Livewire::test(LeadTimes::class)->call('create')->set('form.part_number', '1001001-M01001')->set('form.lead_days', '45')->set('form.eoq', '20')->call('save')->assertHasNoErrors();
        Livewire::test(LeadTimes::class)->call('create')->set('form.part_number', '1001001-M01001')->call('save')->assertHasErrors('form.part_number');   // one per part
        $this->assertSame(20, (int) DB::table('pur_lead_times')->value('eoq'));

        Livewire::test(ResourceMaps::class)->set('resource', '1001001')->set('component', '1001001')->call('add')->assertHasErrors('resource');         // not a resource code
        Livewire::test(ResourceMaps::class)->set('resource', 'R2500000465')->set('component', '1001001')->call('add')->assertHasNoErrors();
        Livewire::test(ResourceMaps::class)->set('resource', 'R2500000465')->set('component', '1001001')->call('add')->assertHasErrors('component');      // once
    }

    public function test_advance_payment_flow(): void
    {
        $po = $this->approvedPo();
        Livewire::test(AdvancePayments::class)->call('create')->set('form.po_no', $po->po_no)->assertSet('form.basic_amount', '11600.00')
            ->set('form.advance_amount', '5000')->set('form.proforma_no', 'PI-9')->call('save')->assertHasNoErrors()->assertSee('AD2600001');
        $id = DB::table('pur_advance_requests')->value('id');

        $page = Livewire::test(AdvancePayments::class)->call('open', $id);
        $page->call('addPayment')->assertHasErrors('payment.amount');                       // not approved yet
        $page->call('decide', 'accounts', true)->assertHasErrors('remarks');               // function head first
        $page->call('decide', 'hod', true)->call('decide', 'accounts', true)->assertSee('approved');
        $page->set('payment.reference', 'UTR1')->set('payment.amount', '6000')->call('addPayment')->assertHasErrors('payment.amount'); // over the advance
        $page->set('payment.amount', '5000')->call('addPayment')->assertHasNoErrors();
        Livewire::test(AdvancePayments::class)->set('filter', 'paid')->assertSee('AD2600001');
    }

    public function test_rfq_and_failure_analysis_and_amendment_reason(): void
    {
        Livewire::test(Rfqs::class)->call('create')->set('form.supplier_id', (string) $this->supplier->id)->set('lines.0.part_number', 'X')->set('lines.0.qty', 2)
            ->call('save')->assertHasErrors('lines.0.part_number');
        Livewire::test(Rfqs::class)->call('create')->set('form.supplier_id', (string) $this->supplier->id)->set('lines.0.part_number', '1001001-M01001')->set('lines.0.qty', 2)
            ->call('save')->assertHasNoErrors();
        $rfq = DB::table('pur_rfqs')->first();
        $this->assertSame('RFQ'.now()->format('ymd').'01', $rfq->number);
        $this->get(route('purchase.rfqs.print', $rfq->id))->assertOk()->assertSee('REQUEST FOR QUOTATION')->assertSee('Body casting 1in');

        $po = $this->approvedPo();
        Livewire::test(OrderForm::class, ['order' => $po])->set('lines.0.qty', 6)->set('lines.1.unit_value', 850)->set('amendReasonCode', '22')->set('amendReason', 'More plugs')
            ->call('save')->assertHasNoErrors();
        $amended = PurchaseOrder::where('amendment_no', 1)->first();
        $this->assertSame([22, ['qty', 'price']], [$amended->amend_reason_code, $amended->amend_flags]);

        DB::table('customers')->insert(['id' => 1, 'code' => '0001', 'company_name' => 'Alpha Refineries', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('work_orders')->insert(['unit' => 1, 'wo_no' => '260101EX', 'wo_type_id' => 1, 'wo_date' => '2026-01-01', 'issue_date' => '2026-01-01', 'customer_id' => 1,
            'loi_no' => 'L', 'customer_po_no' => 'P', 'customer_po_date' => '2026-01-01', 'po_receipt_date' => '2026-01-01', 'currency_id' => 1, 'exchange_factor' => 1,
            'valve_qty' => 1, 'spare_qty' => 0, 'total_value' => 1, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('work_order_lines')->insert(['work_order_id' => DB::table('work_orders')->value('id'), 'item_no' => 1, 'unit_no' => 1, 'serial_no' => '260101-001-001',
            'kind' => 'valve', 'description' => 'Globe valve', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Livewire::test(FailureAnalyses::class)->set('woNo', '260101EX')->assertSee('260101-001-001')
            ->set('entries.260101-001-001.reason', '1')->set('entries.260101-001-001.remarks', 'Customer hold')->call('save')->assertSee('1 serial number(s) saved');
        $this->assertSame(1, (int) DB::table('pur_failure_analyses')->where('serial_no', '260101-001-001')->value('reason_code'));
    }

    public function test_screens_open(): void
    {
        foreach (['masters', 'part-groups', 'expediting', 'evaluations', 'lead-times', 'resource-maps', 'advance-payments', 'rfqs', 'failure-analysis'] as $route) {
            $this->get(route("purchase.{$route}"))->assertOk();
        }
        $this->loginAs($this->userWith());
        $this->get(route('purchase.masters'))->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Purchase;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Models\LookupValue;
use Modules\Purchase\Livewire\OrderApprovals;
use Modules\Purchase\Livewire\OrderForm;
use Modules\Purchase\Livewire\OrderView;
use Modules\Purchase\Livewire\PriceForm;
use Modules\Purchase\Livewire\SupplierForm;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Models\SupplierPrice;
use Modules\Purchase\Services\PurchaseOrderService;
use Tests\TestCase;

/** Purchase checked against the desktop SupplierMaster, suppriceandleadtime, Purchase Order and Poapproval rules. */
class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([[1, 'Indian Rupee', 'INR'], [2, 'US Dollar', 'USD']] as [$id, $name, $code]) {
            LookupValue::create(['list' => 'currency', 'legacy_id' => $id, 'name' => $name, 'meta' => ['code' => $code, 'sales_rate' => $code === 'USD' ? '84' : '1']]);
        }
        LookupValue::create(['list' => 'payment_terms', 'legacy_id' => 1, 'name' => '45 days']);
        foreach (['1001001-M01001' => 'Body casting 1in', '1002001-M03001' => 'Plug 1in'] as $pn => $desc) {
            DB::table('bom_part_numbers')->insert(['part_number' => $pn, 'description' => $desc, 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        }
        $user = $this->userWith(...array_keys(config('fcc_permissions.purchase')));
        $user->forceFill(['empcode' => 'EMP0005'])->save();
        $this->loginAs($user);

        $this->supplier = $this->supplier('Alpha Castings', ['is_approved' => true, 'payment_terms_id' => 1, 'cgst' => 9, 'sgst' => 9, 'min_order_value' => 5000]);
        SupplierPrice::create(['supplier_id' => $this->supplier->id, 'part_number' => '1001001-M01001', 'unit_price' => 2500, 'currency_id' => 1, 'lead_time_days' => 30]);
    }

    private function supplier(string $name, array $values = []): Supplier
    {
        $s = new Supplier(array_merge(['name' => $name, 'address' => 'SIDCO', 'city' => 'Chennai'], $values));
        $s->forceFill(['code' => strtoupper($name[0]).'0'.random_int(10, 99)])->save();

        return $s;
    }

    /** @return array<string, mixed> */
    private function header(array $overrides = []): array
    {
        return array_merge(['po_date' => '2026-11-05', 'po_type' => 0, 'po_for' => 'components', 'supplier_id' => $this->supplier->id, 'quote_ref' => 'Q-118',
            'currency_id' => 1, 'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'ship_company' => 'FCC', 'ship_address1' => 'F-96', 'ship_address2' => 'SIPCOT',
            'ship_city' => 'Chennai', 'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India'], $overrides);
    }

    /** @return list<array<string, mixed>> */
    private function lines(): array
    {
        return [['part_number' => '1001001-M01001', 'qty' => 4, 'unit_value' => 2500, 'due_date' => '2026-12-05'],
            ['part_number' => '1002001-M03001', 'qty' => 2, 'unit_value' => 800, 'due_date' => '2026-12-20']];
    }

    private function place(array $header = [], ?array $lines = null, array $confirm = []): PurchaseOrder
    {
        return app(PurchaseOrderService::class)->place($this->header($header), $lines ?? $this->lines(), $confirm, auth()->user(), 1);
    }

    private function rejects(string $field, callable $call): void
    {
        try {
            $call();
            $this->fail("Expected a validation error on {$field}.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), json_encode($e->errors()));
        }
    }

    public function test_supplier_code_is_first_letter_and_running_number(): void
    {
        $form = fn (string $name) => Livewire::test(SupplierForm::class)->set('form.name', $name)->set('form.address', 'Ambattur')->set('form.city', 'Chennai')
            ->set('contacts.0.name', 'Ravi')->call('save');

        $form('Bharat Forge')->assertHasNoErrors();
        $form('Bimetal Bearings')->assertHasNoErrors();
        $this->assertSame(['B001', 'B002'], Supplier::where('code', 'like', 'B%')->orderBy('code')->pluck('code')->all());
        $this->assertSame('Ravi', Supplier::where('code', 'B001')->first()->contacts->first()->name);

        Livewire::test(SupplierForm::class)->set('form.name', 'Zeta')->set('contacts', [])->call('save')->assertHasErrors(['contacts', 'form.address']);
    }

    public function test_one_price_per_supplier_and_part_number(): void
    {
        Livewire::test(PriceForm::class)->set('form.supplier_id', (string) $this->supplier->id)->set('form.part_number', '1001001-M01001')
            ->set('form.unit_price', '2600')->call('save')->assertHasErrors('form.supplier_id');                     // already mapped
        Livewire::test(PriceForm::class)->set('form.supplier_id', (string) $this->supplier->id)->set('form.part_number', 'NO-SUCH-PN')
            ->set('form.unit_price', '10')->call('save')->assertHasErrors('form.part_number');
        Livewire::test(PriceForm::class)->set('form.supplier_id', (string) $this->supplier->id)->set('form.part_number', '1002001-M03001')
            ->set('form.unit_price', '800')->set('form.lead_time_days', '21')->call('save')->assertHasNoErrors();
        $this->assertSame(2, SupplierPrice::count());
    }

    public function test_po_number_is_financial_year_running_number_and_type_letter(): void
    {
        $numbers = app(PurchaseOrderService::class);
        $this->assertSame('P2600001A', $numbers->nextNumber(Carbon::parse('2026-11-05'), 0));
        $this->assertSame('P2600001C', $numbers->nextNumber(Carbon::parse('2027-03-31'), 3)); // still FY 2026-27
        $this->assertSame('P2700001B', $numbers->nextNumber(Carbon::parse('2027-04-01'), 2));

        $po = $this->place();
        $this->assertSame(['P2600001A', 'requested', '11600.00'], [$po->po_no, $po->approval_status, (string) $po->total_value]);
        $this->assertSame('Body casting 1in', $po->lines->first()->description);
        $this->assertSame('P2600002A', $this->place()->po_no);                                                  // running number shared by the year
        $this->assertEqualsWithDelta(13688.0, $po->taxes()['grand'], 0.001);                                       // + 9 % CGST + 9 % SGST
    }

    public function test_desktop_checks_before_placing_a_po(): void
    {
        $pending = $this->supplier('Pending Works', ['is_approved' => false]);
        $blocked = $this->supplier('Blocked Ltd', ['is_approved' => true, 'status' => 'blocked']);

        $this->assertStringStartsWith('P26', $this->place(['supplier_id' => $pending->id], null, ['below_mov' => true])->po_no); // "approved" is information only
        $this->rejects('form.supplier_id', fn () => $this->place(['supplier_id' => $blocked->id]));                 // block list
        $this->rejects('form.currency_id', fn () => $this->place(['currency_id' => 2]));                            // domestic must be INR
        $this->rejects('form.currency_id', fn () => $this->place(['po_type' => 3]));                                // import must not be INR
        $this->rejects('form.cgst', fn () => $this->place(['igst' => 18]));                                         // CGST/SGST and IGST together
        $this->rejects('confirm.gst_na', fn () => $this->place(['cgst' => 0, 'sgst' => 0]));                        // all GST nil: confirm
        $this->assertSame('P2600002A', $this->place(['cgst' => 0, 'sgst' => 0], null, ['gst_na' => true])->po_no);
        $this->rejects('lines.0.due_date', fn () => $this->place([], [['part_number' => '1001001-M01001', 'qty' => 1, 'unit_value' => 9000, 'due_date' => '2026-11-05']]));
        $this->rejects('lines.0.part_number', fn () => $this->place([], [['part_number' => 'X', 'qty' => 1, 'unit_value' => 9000, 'due_date' => '2026-12-05']]));
        $this->rejects('confirm.below_mov', fn () => $this->place([], [['part_number' => '1002001-M03001', 'qty' => 1, 'unit_value' => 800, 'due_date' => '2026-12-05']]));
        $this->rejects('lines', fn () => $this->place([], array_fill(0, 27, ['part_number' => '1002001-M03001', 'qty' => 1, 'unit_value' => 800, 'due_date' => '2026-12-05'])));
        $this->rejects('form.quote_ref', fn () => $this->place(['quote_ref' => '']));
    }

    public function test_form_takes_supplier_terms_and_prices(): void
    {
        Livewire::test(OrderForm::class)
            ->set('form.supplier_id', (string) $this->supplier->id)
            ->assertSet('form.payment_terms_id', '1')->assertSet('form.cgst', '9')->assertSee('CGST @ 9%')->assertSee('Any reputed')->assertSee('Required along with Material')
            ->set('lines.0.part_number', '1001001-M01001')->assertSet('lines.0.unit_value', 2500.0)                  // supplier price
            ->assertSet('lines.0.due_date', now()->addDays(30)->toDateString())                                      // price lead time
            ->set('lines.0.qty', 3)->set('form.quote_ref', 'Q-77')
            ->call('save')->assertHasNoErrors()->assertRedirect();

        $po = PurchaseOrder::first();
        $this->assertSame(['7500.00', 'EMP0005'], [(string) $po->total_value, $po->created_by_code]);
    }

    public function test_approve_send_modify_and_amend(): void
    {
        $po = $this->place();

        // Modify while awaiting approval keeps the number
        Livewire::test(OrderForm::class, ['order' => $po])->assertSet('lines.0.qty', 4.0)->set('lines.0.qty', 6)->call('save')->assertHasNoErrors();
        $this->assertSame('16600.00', (string) $po->fresh()->total_value);

        Livewire::test(OrderApprovals::class)->assertSee('P2600001A')->call('approve', $po->id)->assertSee('PO P2600001A approved.');
        Livewire::test(OrderView::class, ['order' => $po])->call('send')->assertSee('sent to the supplier');
        $this->assertSame('sent', $po->fresh()->approval_status);

        // Once approved it is amended: new number, approval again, old one kept as amended
        Livewire::test(OrderForm::class, ['order' => $po->fresh()])->assertSet('mode', 'amend')
            ->set('lines.1.qty', 5)->call('save')->assertHasErrors('amend_reason')
            ->set('amendReason', 'Plug qty increased')->call('save')->assertHasNoErrors();
        $amended = PurchaseOrder::where('po_no', 'P2600001A-01')->first();
        $this->assertSame(['requested', 1, 'Plug qty increased'], [$amended->approval_status, $amended->amendment_no, $amended->amend_reason]);
        $this->assertSame('amended', $po->fresh()->status);
        Livewire::test(OrderView::class, ['order' => $amended])->assertSee('Amendment history')->assertSee('P2600001A');

        $this->get(route('purchase.orders.print', $amended))->assertOk()->assertSee('Purchase Order')->assertSee('NOT APPROVED')->assertSee('Plug 1in')
            ->assertSee('Annexure -1 : PO Items Schedule')->assertSee('Amendment No. 01')->assertSee('SGST @ 9% and CGST @ 9%')->assertSee('Page 2 of 2')
            ->assertSee(config('fcc.company.cin'))->assertSee('FR/PU/001 Iss.02');

        // Prepared / approved by come from the employee master (designation and email)
        DB::table('employees')->insert(['empcode' => 'EMP0005', 'name' => 'Periyapandi P', 'designation' => 'Engineer', 'department' => 'Information Technology',
            'email' => 'periyapandi@fccommune.com', 'created_at' => now(), 'updated_at' => now()]);
        $po->forceFill(['created_by_code' => 'EMP0005', 'approved_by_code' => 'EMP0005'])->save();
        $this->get(route('purchase.orders.print', $po))->assertOk()->assertDontSee('NOT APPROVED')
            ->assertSee('Periyapandi P, Engineer-Information Technology')->assertSee('periyapandi@fccommune.com');
    }

    public function test_old_purchase_data_import(): void
    {
        LookupValue::create(['list' => 'price_basis', 'legacy_id' => 1, 'name' => 'Ex-works']);
        $dir = sys_get_temp_dir().'/purimport'.uniqid();
        mkdir($dir);
        $csv = function (string $table, array $rows) use ($dir) {
            $h = fopen("{$dir}/{$table}.csv", 'w');
            foreach ($rows as $r) {
                fputcsv($h, $r, ',', '"', '');
            }
            fclose($h);
        };
        $csv('VendorMaster', [['vendorcode', 'vencompanyname', 'venaddress1', 'venCity', 'Approvedsupplier', 'Inactivesupplier', 'Venactivestatus', 'Critical', 'VendorGST'],
            ['K010', 'Kumar Forgings', 'SIDCO', 'Coimbatore', '0', '0', '0', '1', '33ABCDE1234F1Z5']]);
        $csv('Vendorotherdetails', [['vendorcode', 'PriceBasis', 'PaymentTerms', 'Insurance', 'Frieght', 'PackForward', 'ExciseDuty', 'servicetax', 'SalesTax'],
            ['K010', 'EX-works', '45 Days', 'Not applicable', 'Paid basis', 'Included', 'Not Applicable', 'CGST @ 9%', 'SGST @ 9%']]);
        $csv('VendorContactMaster', [['vendorcode', 'VenCntName', 'VenCntDesg', 'VenCntEmail', 'vencntmobile'], ['K010', 'Senthil', 'Sales', 's@k.in', '98400']]);
        $csv('Pur_SupplierMOV', [['Supcode', 'Minordervalue', 'Lastauditdate'], ['K010', '10000', '2025-06-01 00:00:00']]);
        $csv('VenInvPartMaster', [['ID', 'vendorcode', 'PartNum', 'CurrencyType', 'venPrice', 'wefdate', 'DeliveryLeadTime'],
            ['1', 'K010', '1001001-M01001', 'INR', '2400', '2025-01-01 00:00:00', '30'], ['2', 'K010', '1001001-M01001', 'INR', '2550', '2025-08-01 00:00:00', '28'],
            ['3', 'K010', '1002001-M03001', 'US$', '12', '2025-01-01 00:00:00', '45']]);
        $csv('POMaster', [['POId', 'PONum', 'PODate', 'vendorcode', 'VenQuoteRef', 'PriceBasis', 'PaymentTerms', 'ExciseDuty', 'servicetax', 'SalesTax', 'POStatus', 'POTotal', 'POCurrency', 'POType', 'Poempcode'],
            ['1', 'P2500010A', '2025-09-01 00:00:00', 'K010', 'Q1', 'EX-works', '45 Days', 'IGST @ 18%', 'Not Applicable', 'Not Applicable', '4', '5100', 'INR', '0', 'EMP0005'],
            ['2', 'P2500010A-01', '2025-09-10 00:00:00', 'K010', 'Q1', 'EX-works', '45 Days', 'IGST @ 18%', 'Not Applicable', 'Not Applicable', '5', '7650', 'INR', '0', 'EMP0005']]);
        $csv('POPartDetails', [['PONum', 'PartNum', 'PartUnitValue', 'PartQty', 'PartDueDate', 'PartTotValue', 'PartSNo', 'PartBalQty'],
            ['P2500010A', '1001001-M01001', '2550', '2', '2025-10-01 00:00:00', '5100', '1', '2'], ['P2500010A-01', '1001001-M01001', '2550', '3', '2025-10-01 00:00:00', '7650', '1', '1']]);
        $csv('PONotes', [['PONum', 'PONotes'], ['P2500010A-01', 'Deliver to stores']]);
        $csv('Pur_POApprovalStatus', [['Ponum', 'approvedby', 'approvalstatus', 'approveddate'], ['P2500010A-01', 'EMP0005', '3', '2025-09-11 00:00:00']]);

        $this->artisan('purchase:import-old', ['folder' => $dir])->expectsOutputToContain('Purchase orders: 2')->assertSuccessful();
        $this->artisan('purchase:import-old', ['folder' => $dir])->assertSuccessful(); // loading again updates

        $s = Supplier::where('code', 'K010')->first();
        $this->assertSame(['critical', true, '9.00', '9.00', '10000.00', 'Senthil'], [$s->classification, $s->orderBlock() === null, (string) $s->cgst, (string) $s->sgst, (string) $s->min_order_value, $s->contacts->first()->name]);
        $this->assertSame([1, 1], [$s->price_basis_id, LookupValue::where('list', 'price_basis')->count()]); // "EX-works" matched "Ex-works"
        $this->assertSame(['2550.0000', 28], [(string) $s->prices()->where('part_number', '1001001-M01001')->value('unit_price'), $s->prices()->where('part_number', '1001001-M01001')->value('lead_time_days')]);
        $this->assertSame('USD', LookupValue::where('list', 'currency')->where('legacy_id', $s->prices()->where('part_number', '1002001-M03001')->value('currency_id'))->first()->meta['code']);

        $old = PurchaseOrder::where('po_no', 'P2500010A')->first();
        $new = PurchaseOrder::where('po_no', 'P2500010A-01')->first();
        $this->assertSame(['amended', 'open', 'sent', 1, 'P2500010A', '18.00', 'Deliver to stores'], [$old->status, $new->status, $new->approval_status, $new->amendment_no, $new->base_no, (string) $new->igst, $new->notes]);
        $this->assertSame(['2.000', 'Body casting 1in'], [(string) $new->lines->first()->received_qty, $new->lines->first()->description]);
        $this->assertSame(2, PurchaseOrder::count());
    }

    public function test_permissions(): void
    {
        $po = $this->place();
        $this->loginAs($this->userWith('purchase.orders.view', 'purchase.suppliers.view'));
        $this->get(route('purchase.orders.show', $po))->assertOk();
        $this->get(route('purchase.orders.create'))->assertForbidden();
        $this->get(route('purchase.approvals'))->assertForbidden();
        $this->get(route('purchase.suppliers.create'))->assertForbidden();
        Livewire::test(OrderView::class, ['order' => $po])->call('approve')->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Stores;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Models\LookupValue;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\PurchaseOrderService;
use Modules\Quality\Livewire\InspectionForm;
use Modules\Quality\Services\InspectionService;
use Modules\Stores\Livewire\GrnForm;
use Modules\Stores\Models\Grn;
use Modules\Stores\Services\GrnService;
use Modules\Stores\Services\StockService;
use Tests\TestCase;

class GrnAndInspectionTest extends TestCase
{
    use RefreshDatabase;

    private const PART = '1001001-M01001';

    private PurchaseOrder $po;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-06 10:00:00');
        LookupValue::create(['list' => 'currency', 'legacy_id' => 1, 'name' => 'Indian Rupee', 'meta' => ['code' => 'INR']]);
        DB::table('bom_part_numbers')->insert(['part_number' => self::PART, 'description' => 'Body casting 1in', 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('str_settings')->insert(['unit' => 1, 'open_month' => '2026-11-01']);
        foreach ([10 => 'Quarantine', 1 => 'Quarantine Accepted', 2 => 'Reject', 3 => 'Rework'] as $id => $name) {
            DB::table('qc_status_options')->insert(['id' => $id, 'name' => $name, 'for_grn' => true]);
        }
        $this->loginAs($this->userWith(...[...array_keys(config('fcc_permissions.purchase')), ...array_keys(config('fcc_permissions.stores')), ...array_keys(config('fcc_permissions.quality'))]));

        $supplier = new Supplier(['name' => 'Alpha Castings', 'address' => 'SIDCO', 'city' => 'Chennai', 'cgst' => 9, 'sgst' => 9]);
        $supplier->forceFill(['code' => 'A001'])->save();
        $service = app(PurchaseOrderService::class);
        $this->po = $service->approve($service->place(['po_date' => '2026-11-02', 'po_type' => 0, 'po_for' => 'components', 'supplier_id' => $supplier->id, 'quote_ref' => 'Q1', 'currency_id' => 1,
            'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'ship_company' => 'FCC', 'ship_address1' => 'K22', 'ship_address2' => 'SIPCOT', 'ship_city' => 'Chennai',
            'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India'],
            [['part_number' => self::PART, 'qty' => 10, 'unit_value' => 2500, 'due_date' => '2026-12-05']], [], auth()->user(), 1), auth()->user());
    }

    private function header(array $changes = []): array
    {
        return $changes + ['grn_date' => '2026-11-05', 'invoice_no' => 'INV-1', 'invoice_date' => '2026-11-04', 'gate_no' => 'G1', 'gate_date' => '2026-11-05'];
    }

    private function receive(float $qty = 4, array $header = []): Grn
    {
        return app(GrnService::class)->receive($this->po->fresh(), $this->header($header), [['line_no' => 1, 'qty' => $qty]], auth()->user());
    }

    private function inspect(Grn $grn, array $qty, array $entries = []): Grn
    {
        return app(InspectionService::class)->save($grn->fresh(['lines', 'order']), ['qa_date' => '2026-11-06'], [1 => $qty], $entries, auth()->user());
    }

    private function assertRefused(string $key, callable $action): void
    {
        try {
            $action();
            $this->fail("Expected a refusal on {$key}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_grn_takes_a_number_casting_number_and_po_quantity(): void
    {
        $grn = $this->receive(4);
        $this->assertSame('GRN2600001', $grn->grn_no);
        $this->assertSame('Z00001A4', $grn->lines[0]->batch_no);           // year letter, running number, line letter, quantity
        $this->assertSame('10000.00', (string) $grn->total_value);
        $this->assertSame(Grn::AWAITING_QA, $grn->status);
        $this->assertSame(4.0, (float) $this->po->lines()->first()->received_qty);
        $this->assertSame(0.0, app(StockService::class)->balance(1, self::PART)); // no stock until Quality accepts
        $this->assertSame('AA00001A1', GrnService::castingNumber(27, '00001', 1, 1)); // old code stopped at Z
        $this->assertSame(26, GrnService::financialYear(Carbon::parse('2027-03-31')));
        $this->assertSame(27, GrnService::financialYear(Carbon::parse('2027-04-01')));
    }

    public function test_grn_rules(): void
    {
        $this->assertRefused('lines.1.qty', fn () => $this->receive(11));
        $this->assertRefused('grn_date', fn () => $this->receive(1, ['grn_date' => '2026-11-01']));   // before the PO
        DB::table('str_settings')->update(['open_month' => '2026-12-01']);
        $this->assertRefused('grn_date', fn () => $this->receive(1));                                 // month closed
        DB::table('str_settings')->update(['open_month' => '2026-10-01']);
        $this->assertRefused('grn_date', fn () => $this->receive(1));                                 // month not closed yet
        DB::table('str_settings')->update(['open_month' => '2026-11-01']);
        $this->receive(1);
        $this->assertRefused('invoice_no', fn () => $this->receive(1));                               // repeat invoice in the year
        $this->assertRefused('lines', fn () => $this->receive(0, ['invoice_no' => 'INV-2']));
    }

    public function test_acceptance_fills_stock_and_refused_quantity_goes_back_to_the_po(): void
    {
        $grn = $this->receive(10);
        $this->assertSame('closed', $this->po->fresh()->status);    // nothing left to receive

        $this->assertRefused('lines.1', fn () => $this->inspect($grn, ['qty_accepted' => 7]));                     // must add up
        $this->assertRefused('lines.1', fn () => $this->inspect($grn, ['qty_accepted' => 7, 'qty_rejected' => 3])); // reject needs a status

        $grn = $this->inspect($grn, ['qty_accepted' => 7, 'qty_rejected' => 3], [['line_no' => 1, 'option_id' => 2, 'qty' => 3, 'issues' => ['crack']]]);
        $this->assertSame(Grn::QA_DONE, $grn->status);
        $this->assertSame(7.0, app(StockService::class)->balance(1, self::PART));
        $this->assertSame(7.0, (float) $this->po->lines()->first()->received_qty);  // the supplier still owes 3
        $this->assertSame('open', $this->po->fresh()->status);
        $this->assertDatabaseHas('str_stock_movements', ['part_number' => self::PART, 'type' => 'grn', 'doc_no' => $grn->grn_no, 'balance' => 7]);
        $this->assertSame(2500.0, (float) DB::table('str_stock')->where('part_number', self::PART)->value('unit_value'));

        // Saving again applies only the difference
        $grn = $this->inspect($grn, ['qty_accepted' => 9, 'qty_rejected' => 1], [['line_no' => 1, 'option_id' => 2, 'qty' => 1]]);
        $this->assertSame(9.0, app(StockService::class)->balance(1, self::PART));
        $this->assertSame(9.0, (float) $this->po->lines()->first()->received_qty);
        $this->assertSame(2, DB::table('str_stock_movements')->count());
        $this->assertSame(2, DB::table('qc_inspections')->where('grn_id', $grn->id)->count());

        // Taking back acceptance needs the stock to still be there
        app(StockService::class)->post(1, self::PART, 'issue', 0, 8, Carbon::parse('2026-11-06'));
        $this->assertRefused('stock', fn () => $this->inspect($grn, ['qty_accepted' => 5, 'qty_rejected' => 5], [['line_no' => 1, 'option_id' => 2, 'qty' => 5]]));
        $this->assertSame(1.0, app(StockService::class)->balance(1, self::PART));   // nothing half done
    }

    public function test_quarantine_stays_out_of_stock_and_off_the_po_until_decided(): void
    {
        $grn = $this->inspect($this->receive(5), ['qty_accepted' => 3, 'qty_quarantine' => 2], [['line_no' => 1, 'option_id' => 10, 'qty' => 2]]);
        $this->assertSame(3.0, app(StockService::class)->balance(1, self::PART));
        $this->assertSame(5.0, (float) $this->po->lines()->first()->received_qty);

        $this->inspect($grn, ['qty_accepted' => 3, 'qty_quarantine_accepted' => 2], [['line_no' => 1, 'option_id' => 1, 'qty' => 2]]);
        $this->assertSame(5.0, app(StockService::class)->balance(1, self::PART));
        $this->assertSame(5.0, (float) $this->po->lines()->first()->received_qty);
    }

    public function test_closed_month_locks_the_gan_and_closing_moves_on(): void
    {
        $grn = $this->inspect($this->receive(2), ['qty_accepted' => 2]);
        $stock = app(StockService::class);
        $this->assertRefused('close', fn () => $stock->closeMonth(1));    // November is not over
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->assertSame('2026-12-01', $stock->closeMonth(1)->toDateString());
        $this->assertRefused('grn', fn () => $this->inspect($grn, ['qty_accepted' => 1, 'qty_rejected' => 1], [['line_no' => 1, 'option_id' => 2, 'qty' => 1]]));
    }

    public function test_amendment_keeps_what_was_received(): void
    {
        $this->receive(4);
        $service = app(PurchaseOrderService::class);
        $po = $this->po->fresh('lines');
        $header = $po->only(PurchaseOrderService::FIELDS);
        $header['po_date'] = $po->po_date->toDateString();
        $amended = $service->amend($po, $header, [['part_number' => self::PART, 'qty' => 12, 'unit_value' => 2500, 'due_date' => '2026-12-05']], [], 'More needed', auth()->user());
        $this->assertSame(4.0, (float) $amended->lines[0]->received_qty);
    }

    public function test_screens_work_together(): void
    {
        $this->get(route('stores.grns.index'))->assertOk();
        $this->get(route('stores.stock'))->assertOk();
        $this->get(route('stores.ledger'))->assertOk();
        $this->get(route('stores.closing'))->assertOk();
        $this->get(route('quality.inspections.index'))->assertOk();

        Livewire::test(GrnForm::class)->assertSee($this->po->po_no)->set('orderId', (string) $this->po->id)->assertSee(self::PART)
            ->call('save')->assertHasErrors(['form.invoice_no', 'form.invoice_date', 'form.gate_no'])
            ->set('form.grn_date', '2026-11-05')->set('form.invoice_no', 'INV-9')->set('form.invoice_date', '2026-11-04')->set('form.gate_no', 'G9')->set('form.gate_date', '2026-11-05')
            ->set('lines.1.qty', 3)->call('save')->assertHasNoErrors()->assertRedirect();

        $grn = Grn::first();
        $this->get(route('stores.grns.show', $grn))->assertOk()->assertSee($grn->grn_no);
        $this->get(route('quality.inspections.edit', $grn))->assertOk();

        Livewire::test(InspectionForm::class, ['grn' => $grn])->set('lines.1.qty_rework', 1)->call('acceptRest', 1)->assertSet('lines.1.qty_accepted', 2.0)
            ->set('entry.option_id', '3')->set('entry.qty', 1)->call('addEntry')->assertHasNoErrors()
            ->set('form.qa_date', '2026-11-06')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(2.0, app(StockService::class)->balance(1, self::PART));
    }

    public function test_form_shows_the_service_refusals(): void
    {
        $form = Livewire::test(GrnForm::class)->set('orderId', (string) $this->po->id)
            ->set('form.invoice_no', 'INV-9')->set('form.invoice_date', '2026-11-04')->set('form.gate_no', 'G9')->set('lines.1.qty', 3);

        // Today (6 Nov) is fine; a December date is past the open month and must show on the GRN date input.
        $form->set('form.grn_date', '2026-12-01')->set('form.gate_date', '2026-11-05')->call('save')
            ->assertHasErrors(['form.grn_date'])->assertSee('GRN not saved')->assertSee('Nov 2026 stock is not closed yet');
        $form->set('form.grn_date', '2026-11-05')->set('form.gate_date', '2026-11-06')->call('save')->assertHasErrors(['form.gate_date']);
        $form->set('form.gate_date', '2026-11-05')->set('lines.1.qty', 0)->call('save')->assertHasErrors(['lines'])->assertSee('Kindly enter the qty.');
        $form->set('lines.1.qty', 3)->call('save')->assertHasNoErrors()->assertRedirect();

        Livewire::test(GrnForm::class)->set('orderId', (string) $this->po->id)->set('form.grn_date', '2026-11-05')->set('form.invoice_no', 'INV-9')
            ->set('form.invoice_date', '2026-11-04')->set('form.gate_no', 'G10')->set('form.gate_date', '2026-11-05')->set('lines.1.qty', 1)
            ->call('save')->assertHasErrors(['form.invoice_no']);
    }
}

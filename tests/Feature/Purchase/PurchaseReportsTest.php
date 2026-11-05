<?php

namespace Tests\Feature\Purchase;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Models\LookupValue;
use Modules\Purchase\Livewire\PurchaseReports;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\PurchaseOrderService;
use Modules\Purchase\Services\PurchaseReportService;
use Tests\TestCase;

class PurchaseReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        LookupValue::create(['list' => 'currency', 'legacy_id' => 1, 'name' => 'Indian Rupee', 'meta' => ['code' => 'INR']]);
        DB::table('bom_part_numbers')->insert(['part_number' => '1001001-M01001', 'part_code' => '1001001', 'description' => 'Body casting 1in', 'uom' => 'Each',
            'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pur_part_groups')->insert(['code' => '0', 'description' => 'Body/Bonnet', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pur_part_code_groups')->insert(['part_code' => '1001001', 'group_code' => '0', 'created_at' => now(), 'updated_at' => now()]);

        $this->loginAs($this->userWith(...array_keys(config('fcc_permissions.purchase'))));
        $supplier = new Supplier(['name' => 'Alpha Castings', 'address' => 'SIDCO', 'city' => 'Chennai', 'cgst' => 9, 'sgst' => 9]);
        $supplier->forceFill(['code' => 'A001'])->save();

        $service = app(PurchaseOrderService::class);
        $po = $service->place(['po_date' => '2026-10-01', 'po_type' => 0, 'po_for' => 'components', 'supplier_id' => $supplier->id, 'quote_ref' => 'Q1', 'currency_id' => 1,
            'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'ship_company' => 'FCC', 'ship_address1' => 'F-96', 'ship_address2' => 'SIPCOT', 'ship_city' => 'Chennai',
            'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India'],
            [['part_number' => '1001001-M01001', 'qty' => 4, 'unit_value' => 2500, 'due_date' => '2026-10-20']], [], auth()->user(), 1);
        $service->approve($po, auth()->user());
    }

    public function test_every_report_runs(): void
    {
        $reports = app(PurchaseReportService::class);
        foreach (array_keys(PurchaseReportService::REPORTS) as $key) {
            $result = $reports->run($key, ['from' => '2026-04-01']);
            $this->assertNotEmpty($result['columns'], $key);
        }

        $pending = $reports->run('pending', []);
        $this->assertCount(1, $pending['rows']);
        $this->assertSame(10000.0, $pending['totals']['pending_value']);
        $this->assertSame('Body/Bonnet', $pending['rows'][0]['part_group']);
        $this->assertGreaterThan(0, $pending['rows'][0]['days_late']);

        $this->assertCount(1, $reports->run('oa_pending', [])['rows']);
        $this->assertCount(0, $reports->run('datewise', ['from' => '2026-10-02'])['rows']);
        $this->assertCount(1, $reports->run('datewise', ['group' => '0'])['rows']);
        $this->assertSame(1.0, $reports->run('pending_supplier', [])['totals']['lines']);
    }

    public function test_screen_shows_report_and_exports(): void
    {
        $this->get(route('purchase.reports'))->assertOk()->assertSee('Purchase Reports');

        Livewire::test(PurchaseReports::class)->set('report', 'pending')->assertSee('1001001-M01001')->assertSee('Alpha Castings')
            ->set('report', 'trend')->assertSee('Oct 2026')
            ->call('export')->assertFileDownloaded();
    }
}

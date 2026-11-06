<?php

namespace Tests\Feature\Stores;

use App\Support\UnitContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Models\LookupValue;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\PurchaseOrderService;
use Modules\Quality\Livewire\Cocs;
use Modules\Quality\Livewire\QualityReports;
use Modules\Quality\Services\CocService;
use Modules\Quality\Services\QualityReportService;
use Modules\Stores\Livewire\StockClosing;
use Modules\Stores\Livewire\StoresReports;
use Modules\Stores\Livewire\ValueClosing;
use Modules\Stores\Services\MonthEndService;
use Modules\Stores\Services\StockService;
use Modules\Stores\Services\StoresReportService;
use Tests\TestCase;

class MonthEndTest extends TestCase
{
    use RefreshDatabase;

    private const BAR = 'BAR-1';

    private const IDLE = 'IDLE-1';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-06 10:00:00');
        foreach ([self::BAR, self::IDLE, 'SHAFT-1'] as $p) {
            DB::table('bom_part_numbers')->insert(['part_number' => $p, 'description' => "Part {$p}", 'uom' => 'Each', 'part_status' => 'A', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('str_settings')->insert(['unit' => 1, 'open_month' => '2026-10-01']);
        $this->loginAs($this->userWith(...[...array_keys(config('fcc_permissions.stores')), ...array_keys(config('fcc_permissions.quality'))]));
        $on = Carbon::parse('2026-10-01');
        $this->stock()->post(1, self::BAR, 'opening', 10, 0, $on, ['unit_value' => 100]);
        $this->stock()->post(1, self::IDLE, 'opening', 4, 0, $on, ['unit_value' => 50]);
        DB::table('str_stock')->where('part_number', self::IDLE)->update(['last_moved_on' => '2024-01-10']);
        DB::table('str_stock')->where('part_number', self::BAR)->update(['last_moved_on' => '2026-09-20']);
    }

    private function stock(): StockService
    {
        return app(StockService::class);
    }

    private function monthEnd(): MonthEndService
    {
        return app(MonthEndService::class);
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

    private function supplier(): int
    {
        $supplier = new Supplier(['name' => 'Alpha Castings', 'address' => 'SIDCO', 'city' => 'Chennai', 'cgst' => 9, 'sgst' => 9]);
        $supplier->forceFill(['code' => 'A001'])->save();

        return $supplier->id;
    }

    private function po(string $part, float $price, int $type): PurchaseOrder
    {
        LookupValue::firstOrCreate(['list' => 'currency', 'legacy_id' => 1], ['name' => 'Indian Rupee', 'meta' => ['code' => 'INR']]);
        $service = app(PurchaseOrderService::class);

        return $service->approve($service->place(['po_date' => '2026-11-02', 'po_type' => $type, 'po_for' => 'components', 'supplier_id' => $this->supplier(), 'quote_ref' => 'Q1', 'currency_id' => 1,
            'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'ship_company' => 'FCC', 'ship_address1' => 'K22', 'ship_address2' => 'SIPCOT', 'ship_city' => 'Chennai',
            'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India'],
            [['part_number' => $part, 'qty' => 10, 'unit_value' => $price, 'due_date' => '2026-12-05']], [], auth()->user(), 1), auth()->user());
    }

    public function test_a_sub_contract_receipt_carries_the_material_sent(): void
    {
        $po = $this->po('SHAFT-1', 30, 2);
        $dc = DB::table('str_dcs')->insertGetId(['unit' => 1, 'dc_no' => 'DC9', 'dc_type' => 'subcontract', 'dc_date' => '2026-10-02', 'po_no' => $po->po_no, 'supplier_name' => 'Alpha', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('str_dc_lines')->insert(['dc_id' => $dc, 'sno' => 1, 'part_number' => self::BAR, 'output_part' => 'SHAFT-1', 'qty' => 4, 'unit_value' => 100, 'returned_qty' => 0, 'input_per_output' => 2, 'grn_qty' => 2, 'po_line_no' => 1]);
        DB::table('str_grns')->insert(['unit' => 1, 'grn_no' => 'G9', 'grn_date' => '2026-10-05', 'po_type' => 2, 'po_no' => $po->po_no, 'supplier_id' => $po->supplier_id, 'supplier_name' => 'Alpha', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->stock()->post(1, 'SHAFT-1', 'grn', 2, 0, Carbon::parse('2026-10-05'), ['unit_value' => 30, 'doc_no' => 'G9']);
        $this->monthEnd()->closeStock(1, 'E1');
        $this->monthEnd()->closeValue(1, 'E1');
        $this->assertSame(230.0, (float) DB::table('str_month_stock')->where('part_number', 'SHAFT-1')->value('unit_value')); // 30 charge + 2 x 100 material
    }

    private function dc(string $type, string $date, float $qty, float $back = 0): void
    {
        $id = DB::table('str_dcs')->insertGetId(['unit' => 1, 'dc_no' => 'DC-'.uniqid(), 'dc_type' => $type, 'dc_date' => $date, 'supplier_name' => 'Alpha', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('str_dc_lines')->insert(['dc_id' => $id, 'sno' => 1, 'part_number' => self::BAR, 'qty' => $qty, 'unit_value' => 100, 'returned_qty' => $back, 'input_per_output' => 1, 'grn_qty' => 0]);
    }

    public function test_closing_keeps_the_month_and_marks_non_moving_stock(): void
    {
        $this->stock()->post(1, self::BAR, 'issue', 0, 3, Carbon::parse('2026-10-12'));
        $next = $this->monthEnd()->closeStock(1, 'E1');

        $this->assertSame('2026-11-01', $next->toDateString());
        $bar = DB::table('str_month_stock')->where('part_number', self::BAR)->first();
        $this->assertSame([10.0, 0.0, 3.0, 7.0], [(float) $bar->opening, (float) $bar->receipts, (float) $bar->issues, (float) $bar->closing]);
        $this->assertFalse((bool) $bar->non_moving);
        $this->assertTrue((bool) DB::table('str_month_stock')->where('part_number', self::IDLE)->value('non_moving'));
        $this->assertTrue((bool) DB::table('str_stock')->where('part_number', self::IDLE)->value('non_moving'));
        $this->assertSame(1, (int) DB::table('str_month_closings')->value('non_moving_parts'));
    }

    public function test_recent_stock_with_no_movement_this_month_is_not_non_moving(): void
    {
        $this->monthEnd()->closeStock(1, 'E1');
        $this->assertFalse((bool) DB::table('str_month_stock')->where('part_number', self::BAR)->value('non_moving'));
    }

    public function test_once_non_moving_a_part_stays_so_until_it_moves(): void
    {
        $this->monthEnd()->closeStock(1, 'E1');
        Carbon::setTestNow('2026-12-02 09:00:00');
        DB::table('str_stock')->where('part_number', self::IDLE)->update(['last_moved_on' => '2026-09-01']);
        $this->monthEnd()->closeStock(1, 'E1');
        $this->assertTrue((bool) DB::table('str_month_stock')->where('month', '2026-11-01')->where('part_number', self::IDLE)->value('non_moving'));

        Carbon::setTestNow('2027-01-02 09:00:00');
        $this->stock()->post(1, self::IDLE, 'issue', 0, 1, Carbon::parse('2026-12-10'));
        $this->monthEnd()->closeStock(1, 'E1');
        $this->assertFalse((bool) DB::table('str_month_stock')->where('month', '2026-12-01')->where('part_number', self::IDLE)->value('non_moving'));
    }

    public function test_goods_out_past_180_days_stop_the_closing(): void
    {
        $this->dc('returnable', '2026-04-01', 2);
        $this->dc('returnable', '2026-04-01', 2, 2);   // fully back
        $this->dc('returnable', '2026-09-01', 2);      // not yet 180 days
        $this->dc('non_returnable', '2026-01-01', 2);  // not coming back

        $this->assertCount(1, $this->monthEnd()->overdueDcs(1));
        $this->refused('close', fn () => $this->monthEnd()->closeStock(1, 'E1'));
        $this->assertSame('2026-10-01', $this->stock()->openMonth(1)->toDateString());
        Livewire::test(StockClosing::class)->assertSee('Goods on DC past 180 days (1)');
    }

    public function test_a_balance_the_ledger_cannot_prove_stops_the_closing(): void
    {
        DB::table('str_stock')->where('part_number', self::BAR)->update(['on_hand' => 11]);
        $this->assertSame(self::BAR, $this->monthEnd()->unproved(1)->first()->part_number);
        $this->refused('close', fn () => $this->monthEnd()->closeStock(1, 'E1'));
    }

    public function test_the_month_must_be_over(): void
    {
        DB::table('str_settings')->update(['open_month' => '2026-11-01']);
        $this->refused('close', fn () => $this->monthEnd()->closeStock(1, 'E1'));
        $this->assertSame(0, DB::table('str_month_closings')->count());
    }

    public function test_value_closing_sets_the_weighted_average_cost(): void
    {
        $this->stock()->post(1, self::BAR, 'grn', 10, 0, Carbon::parse('2026-10-05'), ['unit_value' => 200, 'doc_no' => 'GRN1']);
        $this->stock()->post(1, self::BAR, 'issue', 0, 5, Carbon::parse('2026-10-08'));
        $this->monthEnd()->closeStock(1, 'E1');
        $done = $this->monthEnd()->closeValue(1, 'E1');

        $bar = DB::table('str_month_stock')->where('part_number', self::BAR)->first();
        $this->assertSame(150.0, (float) $bar->unit_value);               // (10 x 100 + 10 x 200) / 20, issues do not change it
        $this->assertSame(2250.0, (float) $bar->value);                   // 15 left
        $this->assertSame(50.0, (float) DB::table('str_month_stock')->where('part_number', self::IDLE)->value('unit_value')); // no receipt keeps its rate
        $this->assertSame(2450.0, (float) $done->closing_value);
        $this->assertSame(150.0, (float) DB::table('str_stock')->where('part_number', self::BAR)->value('unit_value'));
    }

    public function test_value_closing_leaves_the_running_rate_of_a_part_received_since(): void
    {
        $this->monthEnd()->closeStock(1, 'E1');
        $this->stock()->post(1, self::BAR, 'grn', 10, 0, Carbon::parse('2026-11-04'), ['unit_value' => 300, 'doc_no' => 'GRN2']);
        $this->monthEnd()->closeValue(1, 'E1');
        $this->assertSame(200.0, (float) DB::table('str_stock')->where('part_number', self::BAR)->value('unit_value'));
    }

    public function test_a_receipt_with_no_value_must_get_one_first(): void
    {
        $this->stock()->post(1, 'SHAFT-1', 'adjust', 2, 0, Carbon::parse('2026-10-09'), ['doc_no' => 'ADJ1']);
        $this->monthEnd()->closeStock(1, 'E1');
        $this->refused('value', fn () => $this->monthEnd()->closeValue(1, 'E1'));

        $id = $this->monthEnd()->unvalued(1, '2026-10-01')->first()->id;
        $screen = Livewire::test(ValueClosing::class)->assertSee('ADJ1')->set("values.{$id}", '0')->call('saveValue', $id)->assertHasErrors('value');
        $screen->set("values.{$id}", '75')->call('saveValue', $id)->assertHasNoErrors()->call('close')->assertSee('Oct 2026 value closed.');
        $this->assertSame(75.0, (float) DB::table('str_month_stock')->where('part_number', 'SHAFT-1')->value('unit_value'));
    }

    public function test_a_part_with_no_rate_takes_its_last_po_price(): void
    {
        $this->stock()->post(1, 'SHAFT-1', 'return', 2, 0, Carbon::parse('2026-10-09'));
        $this->po('SHAFT-1', 40, 0);
        $this->monthEnd()->closeStock(1, 'E1');
        $this->monthEnd()->closeValue(1, 'E1');
        $this->assertSame(40.0, (float) DB::table('str_month_stock')->where('part_number', 'SHAFT-1')->value('unit_value'));
    }

    public function test_a_later_month_needs_the_earlier_value_closed(): void
    {
        $this->monthEnd()->closeStock(1, 'E1');
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->monthEnd()->closeStock(1, 'E1');
        $this->refused('value', fn () => $this->monthEnd()->closeValue(1, 'E1'));
    }

    public function test_every_stores_report_runs_and_the_screens_open(): void
    {
        $this->dc('returnable', '2026-09-01', 2);
        app()->make(UnitContext::class)->set(1);
        foreach (array_keys(StoresReportService::REPORTS) as $report) {
            $result = app(StoresReportService::class)->run($report, ['from' => '2026-04-01']);
            $this->assertNotEmpty($result['columns'], $report);
            Livewire::test(StoresReports::class)->set('report', $report)->assertOk();
        }
        foreach (array_keys(QualityReportService::REPORTS) as $report) {
            Livewire::test(QualityReports::class)->set('report', $report)->assertOk();
        }
        $this->get(route('stores.closing'))->assertOk();
        $this->get(route('stores.value-closing'))->assertOk();
        $this->get(route('stores.reports'))->assertOk();
        $this->get(route('quality.reports'))->assertOk();
        $this->get(route('quality.cocs'))->assertOk();
    }

    public function test_non_moving_report_follows_the_months_chosen(): void
    {
        app()->make(UnitContext::class)->set(1);
        $parts = fn (string $months) => app(StoresReportService::class)->run('non_moving', ['to' => '2026-11-06', 'months' => $months])['rows']->pluck('part')->all();
        $this->assertSame([self::IDLE], $parts('18'));
        $this->assertSame([], $parts('36'));
    }

    public function test_a_closed_month_shows_what_was_kept(): void
    {
        app()->make(UnitContext::class)->set(1);
        $this->dc('returnable', '2026-09-01', 2);
        $this->monthEnd()->closeStock(1, 'E1');
        DB::table('str_dc_lines')->update(['returned_qty' => 2]);
        $service = app(StoresReportService::class);
        $this->assertSame(2.0, $service->run('wip_sc', ['month' => '2026-10-01'])['totals']['qty']);
        $this->assertSame(0.0, $service->run('wip_sc', [])['totals']['qty']);
        $this->assertSame(10.0, $service->run('statement', ['month' => '2026-10-01'])['rows']->firstWhere('part', self::BAR)['closing']);
    }

    private function grn(string $no, int $supplier, array $line): void
    {
        $id = DB::table('str_grns')->insertGetId(['unit' => 1, 'grn_no' => $no, 'grn_date' => '2026-10-05', 'qa_date' => '2026-10-06', 'po_type' => 0, 'po_no' => 'P1', 'supplier_id' => $supplier, 'supplier_name' => 'Alpha', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('str_grn_lines')->insert($line + ['grn_id' => $id, 'line_no' => 1, 'part_number' => self::BAR, 'unit_value' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_supplier_rating_follows_the_desktop_formula(): void
    {
        app()->make(UnitContext::class)->set(1);
        $this->grn('G1', $this->supplier(), ['qty_received' => 10, 'qty_accepted' => 8, 'qty_quarantine_accepted' => 1, 'qty_rejected' => 1]);
        $row = app(QualityReportService::class)->run('performance', ['from' => '2026-10-01'])['rows']->first();
        $this->assertSame(89.55, $row['rating']);                         // 8 x 95 / 10 + 1 x 0.9 x 95 / 10 + 5

        DB::table('pur_part_groups')->insert(['code' => 'G', 'description' => 'Castings', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pur_part_sub_groups')->insert(['group_code' => 'G', 'code' => 'S', 'description' => 'Raw', 'rm_category' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bom_part_numbers')->where('part_number', self::BAR)->update(['part_code' => 'PC']);
        DB::table('pur_part_code_groups')->insert(['part_code' => 'PC', 'group_code' => 'G', 'sub_group_code' => 'S', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(76.2, app(QualityReportService::class)->run('performance', ['from' => '2026-10-01'])['rows']->first()['rating']); // weight 80
    }

    public function test_qc_status_lists_the_issues_by_name(): void
    {
        app()->make(UnitContext::class)->set(1);
        $this->grn('G2', $this->supplier(), ['qty_received' => 5, 'qty_rejected' => 5]);
        DB::table('qc_status_options')->insert(['id' => 2, 'name' => 'Reject', 'for_grn' => true]);
        DB::table('qc_status_entries')->insert(['grn_id' => DB::table('str_grns')->value('id'), 'line_no' => 1, 'sno' => 1, 'option_id' => 2, 'qty' => 5, 'issues' => json_encode(['dimensionalissue', 'hydroleak']), 'created_at' => now(), 'updated_at' => now()]);
        $row = app(QualityReportService::class)->run('qc_status', ['from' => '2026-10-01'])['rows']->first();
        $this->assertSame('Reject', $row['decision']);
        $this->assertSame('Dimensional, Hydro leak', $row['issues']);
    }

    private function serial(): void
    {
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260042DE', 'serial_no' => '260042-001-001', 'bom_no' => 'B1', 'tag_no' => 'T', 'qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bom_assembly_lines')->insert(['bom_no' => 'B1', 'sno' => 1, 'part_number' => self::BAR, 'qty' => 2]);
        DB::table('bom_tree_items')->insert(['tree_no' => 'T1', 'parent_part_number' => self::BAR, 'child_part_number' => 'SHAFT-1', 'qty' => 3, 'part_type' => 'P', 'order_by' => 1, 'lead_days' => 0]);
    }

    public function test_coc_is_numbered_per_work_order_and_prints(): void
    {
        $this->serial();
        $screen = Livewire::test(Cocs::class)->set('serial', '260042-001-001')->call('find')->assertSee(self::BAR)->assertDontSee('SHAFT-1')
            ->set('picked.0', true)->call('add')->set('cart.0.heat_no', 'H77')->set('head.coc_type', '2')->set('head.customer', 'Acme')->call('save')->assertHasNoErrors()->assertSee('COC/260042/001 saved.');
        $coc = DB::table('qc_cocs')->first();
        $this->assertSame(['260042/001', 2, '260042DE'], [$coc->coc_no, (int) $coc->coc_type, $coc->wo_no]);
        $this->assertSame('H77', DB::table('qc_coc_lines')->value('heat_no'));

        $screen->set('serial', '260042-001-001')->set('bomKind', 'detailed')->call('find')->assertSee('SHAFT-1')->set('picked.0', true)->call('add')->call('save')->assertSee('COC/260042/002 saved.');
        $this->assertSame('NA', DB::table('qc_coc_lines')->orderByDesc('id')->value('heat_no'));

        $this->get(route('quality.cocs.print', $coc->id))->assertOk()->assertSee('COC/260042/001')->assertSee('BS EN 10204:2004 Type 2.2')->assertSee('H77')->assertSee('Acme');
    }

    public function test_detailed_bom_multiplies_the_tree_quantity(): void
    {
        $this->serial();
        $lines = app(CocService::class)->bomLines('260042-001-001', true);
        $this->assertSame(6.0, $lines->firstWhere('part_number', 'SHAFT-1')['qty']);
    }

    public function test_coc_refuses_what_the_desktop_refused(): void
    {
        $this->serial();
        Livewire::test(Cocs::class)->call('find')->assertHasErrors('serial')->set('serial', 'NOPE')->call('find')->assertHasErrors('serial');
        $this->refused('coc', fn () => app(CocService::class)->save(1, ['wo_no' => '260042DE', 'coc_type' => 1], [], 'E1'));
        $this->refused('head.coc_type', fn () => app(CocService::class)->save(1, ['wo_no' => '260042DE', 'coc_type' => 9], [['serial_no' => 'S', 'part_number' => self::BAR, 'qty' => 1]], 'E1'));
        $this->refused('cart.0.qty', fn () => app(CocService::class)->save(1, ['wo_no' => '260042DE', 'coc_type' => 1, 'customer' => '', 'project' => '', 'customer_po' => ''], [['serial_no' => 'S', 'part_number' => self::BAR, 'qty' => 0]], 'E1'));
    }

    public function test_a_coc_covers_one_work_order(): void
    {
        $this->serial();
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260050DE', 'serial_no' => '260050-001-001', 'bom_no' => 'B1', 'tag_no' => 'T', 'qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Livewire::test(Cocs::class)->set('serial', '260042-001-001')->call('find')->assertHasNoErrors()->set('serial', '260050-001-001')->call('find')->assertHasErrors('serial');
    }

    public function test_a_coc_of_another_unit_does_not_print(): void
    {
        $id = DB::table('qc_cocs')->insertGetId(['unit' => 2, 'coc_no' => '260042/009', 'coc_date' => '2026-11-06', 'coc_type' => 1, 'wo_no' => 'W', 'serial_no' => 'S', 'created_at' => now(), 'updated_at' => now()]);
        $this->get(route('quality.cocs.print', $id))->assertNotFound();
    }
}

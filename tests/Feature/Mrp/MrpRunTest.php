<?php

namespace Tests\Feature\Mrp;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Mrp\Livewire\MrpDashboard;
use Modules\Mrp\Livewire\ShortageList;
use Modules\Mrp\Services\MrpRunner;
use Modules\Stores\Services\IssueService;
use Tests\TestCase;

class MrpRunTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-06 10:00:00');
        // Two serials wanting one valve body each; the body (M) is made from a casting and a bar
        foreach ([['S-1', '2026-11-20', 'B1'], ['S-2', '2026-12-20', 'B2']] as [$serial, $date, $bom]) {
            DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260001EX', 'serial_no' => $serial, 'bom_no' => "{$bom}-01", 'qty' => 1, 'assembly_date' => $date, 'status' => 5, 'old_status' => 2, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured']);
            // the released BOM; the WO already points at a newer draft
            DB::table('bom_assemblies')->insert([['bom_no' => $bom, 'serial_no' => $serial, 'status' => 2, 'process_status' => 5, 'planned_delivery' => $date, 'planned_by' => 'E1'], ['bom_no' => "{$bom}-01", 'serial_no' => $serial, 'status' => 0, 'process_status' => 0, 'planned_delivery' => null, 'planned_by' => null]]);
            DB::table('bom_assembly_lines')->insert([['bom_no' => $bom, 'sno' => 1, 'part_number' => 'BODY', 'qty' => 1, 'part_type' => 'M', 'part_name' => 'TREE1'], ['bom_no' => "{$bom}-01", 'sno' => 1, 'part_number' => 'WRONG', 'qty' => 9, 'part_type' => 'P', 'part_name' => null]]);
        }
        DB::table('bom_tree_items')->insert([
            ['tree_no' => 'TREE1', 'parent_part_number' => 'BODY', 'child_part_number' => 'CASTING', 'qty' => 2, 'part_type' => 'P', 'order_by' => 1, 'lead_days' => 0],
            ['tree_no' => 'TREE1', 'parent_part_number' => 'BODY', 'child_part_number' => 'BAR', 'qty' => 1, 'part_type' => 'P', 'order_by' => 2, 'lead_days' => 0],
        ]);
    }

    private function row(string $serial, string $part): ?object
    {
        return DB::table('mrp_shortages')->where('serial_no', $serial)->where('part_number', $part)->first();
    }

    public function test_stock_goes_to_the_earliest_serial_and_the_rest_explodes_to_children(): void
    {
        DB::table('str_stock')->insert(['unit' => 1, 'part_number' => 'BODY', 'on_hand' => 1]);
        DB::table('str_stock')->insert(['unit' => 1, 'part_number' => 'CASTING', 'on_hand' => 1]);

        $run = app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(2, (int) $run->serials);

        $this->assertSame(1.0, (float) $this->row('S-1', 'BODY')->allocated);   // first by assembly date
        $this->assertNull($this->row('S-1', 'CASTING'));                         // a covered body needs no children
        $this->assertSame(1.0, (float) $this->row('S-2', 'BODY')->to_order);
        $casting = $this->row('S-2', 'CASTING');
        $this->assertSame([2.0, 1.0, 1.0], [(float) $casting->required, (float) $casting->allocated, (float) $casting->to_order]);
        $this->assertSame(1, (int) $casting->level);
        $this->assertSame(0, DB::table('mrp_shortages')->where('part_number', 'WRONG')->count());

        // Indent = demand - stock
        $this->assertSame(1.0, (float) DB::table('mrp_indents')->where('part_number', 'CASTING')->value('qty'));
        $this->assertSame(1.0, (float) DB::table('mrp_indents')->where('part_number', 'BODY')->value('qty'));
    }

    public function test_what_was_issued_to_a_serial_is_not_needed_again(): void
    {
        DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => 'ISS1', 'serial_no' => 'S-1', 'system_generated' => true]);
        DB::table('str_issue_order_lines')->insert(['iss_no' => 'ISS1', 'sno' => 1, 'part_number' => 'BODY', 'qty_required' => 1, 'qty_issued' => 1]);

        app(MrpRunner::class)->run(1, 'test');
        $this->assertNull($this->row('S-1', 'BODY'));
        $this->assertSame(1.0, (float) $this->row('S-2', 'BODY')->to_order);
    }

    public function test_goods_out_on_dcs_cover_a_shortage(): void
    {
        $dc = fn (string $no, string $type) => DB::table('str_dcs')->insertGetId(['unit' => 1, 'dc_no' => $no, 'dc_type' => $type, 'dc_date' => '2026-11-01', 'created_at' => now(), 'updated_at' => now()]);
        // 4 bars at 2 per body, 2 returned unused: one body still to come
        DB::table('str_dc_lines')->insert(['dc_id' => $dc('DC1', 'subcontract'), 'sno' => 1, 'part_number' => 'BAR', 'output_part' => 'BODY', 'input_per_output' => 2, 'qty' => 4, 'returned_qty' => 2, 'grn_qty' => 0, 'unit_value' => 1]);
        DB::table('str_dc_lines')->insert(['dc_id' => $dc('DC2', 'returnable'), 'sno' => 1, 'part_number' => 'BODY', 'input_per_output' => 1, 'qty' => 1, 'returned_qty' => 0, 'grn_qty' => 0, 'unit_value' => 1]);
        DB::table('str_dc_lines')->insert(['dc_id' => $dc('DC3', 'rework'), 'sno' => 1, 'part_number' => 'BODY', 'input_per_output' => 1, 'qty' => 1, 'returned_qty' => 0, 'grn_qty' => 0, 'unit_value' => 1]); // not counted
        DB::table('str_dcs')->where('dc_no', 'DC2')->update(['dc_date' => '2023-05-01']); // too old to count

        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(1.0, (float) $this->row('S-1', 'BODY')->ordered_qty);
        $this->assertStringContainsString('DC1', $this->row('S-1', 'BODY')->references);
        $this->assertSame(1.0, (float) $this->row('S-2', 'BODY')->to_order);
    }

    public function test_inspection_then_po_cover_a_shortage_before_ordering(): void
    {
        $supplier = DB::table('pur_suppliers')->insertGetId(['code' => 'A001', 'name' => 'Alpha', 'address' => 'x', 'city' => 'y', 'created_at' => now(), 'updated_at' => now()]);
        $grn = DB::table('str_grns')->insertGetId(['unit' => 1, 'grn_no' => 'GRN2600001', 'grn_date' => '2026-11-01', 'po_no' => 'P1', 'status' => 0]);
        DB::table('str_grn_lines')->insert(['grn_id' => $grn, 'line_no' => 1, 'part_number' => 'BODY', 'qty_received' => 1]);
        $order = DB::table('pur_orders')->insertGetId(['unit' => 1, 'po_no' => 'P2600002A', 'base_no' => 'P2600002A', 'po_date' => '2026-11-02', 'po_type' => 0, 'supplier_id' => $supplier, 'quote_ref' => 'Q', 'currency_id' => 1, 'status' => 'open', 'approval_status' => 'approved',
            'ship_company' => 'F', 'ship_address1' => 'a', 'ship_address2' => 'b', 'ship_city' => 'c', 'ship_state' => 'd', 'ship_pincode' => '1', 'ship_country' => 'I', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pur_order_lines')->insert(['order_id' => $order, 'line_no' => 1, 'part_number' => 'BODY', 'qty' => 1, 'unit_value' => 1, 'total_value' => 1, 'due_date' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);

        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(1.0, (float) $this->row('S-1', 'BODY')->inspection_qty);
        $this->assertStringContainsString('GRN2600001', $this->row('S-1', 'BODY')->references);
        $this->assertSame(1.0, (float) $this->row('S-2', 'BODY')->ordered_qty);
        $this->assertSame(0, DB::table('mrp_shortages')->where('part_number', 'CASTING')->count());
        $this->assertSame(0, DB::table('mrp_indents')->count());
    }

    public function test_held_cancelled_and_fully_issued_serials_are_left_out(): void
    {
        DB::table('mrp_serials')->where('serial_no', 'S-1')->update(['hold_status' => 'H']);
        DB::table('mrp_serials')->where('serial_no', 'S-2')->update(['status' => 10]);
        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(0, DB::table('mrp_shortages')->count());
    }

    public function test_resource_requirements_are_demand_once_each(): void
    {
        DB::table('mrp_resource_requirements')->insert([['unit' => 1, 'wo_no' => '240006CC', 'serial_no' => 'CRR1', 'part_number' => 'RES-1', 'qty' => 3, 'received_qty' => 1, 'status' => 4, 'required_on' => '2026-11-25'],
            ['unit' => 1, 'wo_no' => '240006CC', 'serial_no' => 'CRR1', 'part_number' => 'RES-2', 'qty' => 5, 'received_qty' => 0, 'status' => 10, 'required_on' => '2026-11-25']]);
        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(2.0, (float) $this->row('CRR1', 'RES-1')->to_order);
        $this->assertNull($this->row('CRR1', 'RES-2')); // not approved
    }

    public function test_a_new_run_replaces_the_last_and_screens_work(): void
    {
        $this->loginAs($this->userWith('mrp.view', 'mrp.run'));
        foreach (['mrp.index', 'mrp.shortages', 'mrp.indents'] as $route) {
            $this->get(route($route))->assertOk();
        }
        Livewire::test(MrpDashboard::class)->call('runNow')->assertSee('MRP finished')->call('runNow');
        $this->assertSame(2, DB::table('mrp_runs')->count());
        $this->assertSame(1, DB::table('mrp_shortages')->where('serial_no', 'S-1')->where('part_number', 'BODY')->count());
        Livewire::test(ShortageList::class)->assertSee('BODY')->call('export')->assertFileDownloaded();
    }

    public function test_a_newly_released_bom_gets_its_indents_and_opens_for_the_assembly_order(): void
    {
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260002VD', 'serial_no' => 'S-3', 'bom_no' => 'B3', 'qty' => 1, 'assembly_date' => '2026-11-25', 'status' => 2, 'old_status' => 0, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured']);
        DB::table('bom_assemblies')->insert(['bom_no' => 'B3', 'serial_no' => 'S-3', 'status' => 2, 'process_status' => 2, 'planned_delivery' => '2026-12-05', 'planned_by' => 'E1']);
        DB::table('bom_assembly_lines')->insert(['bom_no' => 'B3', 'sno' => 1, 'part_number' => 'BODY', 'qty' => 1, 'part_type' => 'M', 'part_name' => 'TREE1']);
        $this->assertSame([], app(IssueService::class)->availableBoms(1)->pluck('serial_no')->all(), 'no assembly order before MRP');

        app(MrpRunner::class)->run(1, 'test');
        $this->assertNotNull($this->row('S-3', 'BODY'));
        $this->assertSame(2, (int) DB::table('mrp_serials')->where('serial_no', 'S-3')->value('old_status'));
        $this->assertSame(['S-3'], app(IssueService::class)->availableBoms(1)->pluck('serial_no')->all());
        $this->assertSame(2, (int) DB::table('mrp_serials')->where('serial_no', 'S-1')->value('old_status'), 'amended serials keep theirs');
    }
}

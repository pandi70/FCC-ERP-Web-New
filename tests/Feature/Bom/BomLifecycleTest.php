<?php

namespace Tests\Feature\Bom;

use App\Support\UnitContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Bom\Livewire\AssemblyBomForm;
use Modules\Bom\Livewire\AssemblyBomList;
use Modules\Bom\Livewire\BomReports;
use Modules\Bom\Services\AssemblyBomService;
use Modules\Bom\Services\BomReportService;
use Modules\Mrp\Services\MrpRunner;
use Modules\Stores\Services\IssueService;
use Tests\TestCase;

class BomLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private AssemblyBomService $boms;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 10:00:00');
        foreach (['BODY' => 'approved', 'CASTING' => 'approved', 'GASKET' => 'approved', 'NEW-PART' => 'requested', 'SPARE-PLUG' => 'approved', 'BAR' => 'approved'] as $part => $status) {
            DB::table('bom_part_numbers')->insert(['part_number' => $part, 'description' => "{$part} item", 'uom' => 'Each', 'part_code' => "PC-{$part}", 'mat_code' => 'M1', 'approval_status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('bom_tree_items')->insert(['tree_no' => 'TREE1', 'parent_part_number' => 'BODY', 'child_part_number' => 'CASTING', 'qty' => 1, 'part_type' => 'P', 'order_by' => 1, 'lead_days' => 0]);
        DB::table('bom_tree_items')->insert(['tree_no' => 'TREE2', 'parent_part_number' => 'SPARE-PLUG', 'child_part_number' => 'BAR', 'qty' => 1, 'part_type' => 'P', 'order_by' => 1, 'lead_days' => 0]);
        $this->serial('S-1', '260001EX');
        $this->loginAs($this->userWith('bom.assembly.view', 'bom.assembly.create', 'bom.assembly.check', 'bom.assembly.plan'));
        app(UnitContext::class)->set(1);
        $this->boms = app(AssemblyBomService::class);
    }

    private function serial(string $serial, string $wo, array $changes = []): void
    {
        DB::table('mrp_serials')->insert($changes + ['unit' => 1, 'wo_no' => $wo, 'serial_no' => $serial, 'tag_no' => 'FV-1', 'qty' => 1, 'status' => 0, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured']);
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

    private function draft(): string
    {
        $no = $this->boms->create(1, 'S-1', auth()->user())->bom_no;
        $this->boms->addLine($no, 'BODY', 1, 'A');

        return $no;
    }

    private function live(): string
    {
        $no = $this->draft();
        $this->boms->issueForChecking($no, auth()->user());
        $this->boms->release($no, auth()->user());
        $this->boms->releaseForIndent($no, '2026-12-20', '2027-01-10', auth()->user());

        return $no;
    }

    public function test_an_amendment_needs_its_type_and_category(): void
    {
        $no = $this->live();
        $this->refused('amend_type', fn () => $this->boms->amend($no, auth()->user(), '', '5'));
        $this->refused('amend_category', fn () => $this->boms->amend($no, auth()->user(), 'A', null));
        $this->refused('amend_category', fn () => $this->boms->amend($no, auth()->user(), 'A', '99'));
        $new = $this->boms->amend($no, auth()->user(), 'A', '1');
        $this->assertSame(['A', '1', $no], [$new->amend_type, $new->amend_category, $new->old_bom_no]);
        $this->assertSame('live', $this->boms->find($no)->stage);
    }

    public function test_type_b_stops_mrp_for_the_old_bom_at_once(): void
    {
        $no = $this->live();
        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(1, DB::table('mrp_shortages')->where('part_number', 'BODY')->count());

        $new = $this->boms->amend($no, auth()->user(), 'B', '5')->bom_no;
        $old = $this->boms->find($no);
        $this->assertSame(['superseded', 7], [$old->stage, (int) $old->process_status]);
        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(0, DB::table('mrp_shortages')->where('part_number', 'BODY')->count());   // nothing planned until the new one goes live

        $this->boms->issueForChecking($new, auth()->user());
        $this->boms->release($new, auth()->user());
        $this->boms->releaseForIndent($new, '2026-12-22', '2027-01-12', auth()->user());
        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(1, DB::table('mrp_shortages')->where('part_number', 'BODY')->count());
        $this->assertSame('superseded', $this->boms->find($no)->stage);
    }

    public function test_a_hold_stops_the_serial_until_a_type_b_amendment(): void
    {
        $no = $this->live();
        $this->boms->hold($no, auth()->user());
        $this->assertSame(3, (int) DB::table('mrp_serials')->where('serial_no', 'S-1')->value('status'));
        $this->refused('bom', fn () => $this->boms->hold($no, auth()->user()));
        $this->refused('amend_type', fn () => $this->boms->amend($no, auth()->user(), 'A', '5'));

        $new = $this->boms->amend($no, auth()->user(), 'B', '5');
        $this->assertSame("{$no}-01", $new->bom_no);
        $this->assertNull($this->boms->find($no)->held_at);
        $this->assertSame(2, (int) DB::table('mrp_serials')->where('serial_no', 'S-1')->value('status'));   // its status before the hold
    }

    public function test_a_held_bom_not_yet_live_reopens_as_a_draft(): void
    {
        $no = $this->draft();
        $this->boms->issueForChecking($no, auth()->user());
        $this->boms->hold($no, auth()->user());
        $this->refused('bom', fn () => $this->boms->release($no, auth()->user()));
        $this->refused('bom', fn () => $this->boms->addLine($no, 'GASKET', 1, null));

        $same = $this->boms->amend($no, auth()->user(), 'B', '3');
        $this->assertSame([$no, 'draft', 'B'], [$same->bom_no, $same->stage, $same->amend_type]);
        $this->assertNull($same->held_at);
        $this->boms->addLine($no, 'GASKET', 1, null);
    }

    public function test_an_assembly_order_stops_a_hold(): void
    {
        $no = $this->live();
        DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => 'ISS1', 'serial_no' => 'S-1', 'iss_type' => 0, 'system_generated' => true, 'completed' => 0, 'status' => 0, 'ord_qty' => 1, 'comp_qty' => 0, 'iss_date' => '2026-12-01']);
        $this->refused('bom', fn () => $this->boms->hold($no, auth()->user()));
        DB::table('str_issue_orders')->update(['completed' => 5]);   // reversed
        $this->boms->hold($no, auth()->user());
        $this->assertNotNull($this->boms->find($no)->held_at);
    }

    public function test_a_spare_bom_is_its_part_tree_and_is_released_at_once(): void
    {
        $this->serial('SP-1', '260002EX', ['spare' => true, 'tag_no' => 'SPARE-PLUG', 'qty' => 3]);
        $this->serial('SP-2', '260003EX', ['spare' => true, 'tag_no' => 'GASKET']);
        $this->serial('SP-3', '260004SD', ['spare' => true, 'tag_no' => 'SPARE-PLUG']);
        $this->serial('SP-4', '260005EX', ['spare' => true, 'tag_no' => 'SPARE-PLUG', 'manufacture_status' => 'Trading']);
        $this->assertSame(['SP-1', 'SP-2'], $this->boms->spareSerials(1)->pluck('serial_no')->all());

        $this->refused('spare', fn () => $this->boms->createSpare(1, 'SP-2', auth()->user()));   // a bought part has no tree
        $this->refused('spare', fn () => $this->boms->createSpare(1, 'SP-3', auth()->user()));
        $bom = $this->boms->createSpare(1, 'SP-1', auth()->user());
        $this->assertSame(['released', true, 1, 1], [$bom->stage, (bool) $bom->spare, (int) $bom->status, (int) $bom->process_status]);
        $line = DB::table('bom_assembly_lines')->where('bom_no', $bom->bom_no)->first();
        $this->assertSame(['SPARE-PLUG', 1.0, 'M', 'TREE2'], [$line->part_number, (float) $line->qty, $line->part_type, $line->part_name], 'one per unit, as the desktop');
        $this->assertSame(['SPARE-PLUG' => 3.0], app(IssueService::class)->orderParts($bom->bom_no, 3), 'the order for the 3 spares asks for 3, not 9');
        $this->assertSame(['SP-2'], $this->boms->spareSerials(1)->pluck('serial_no')->all());

        $this->boms->releaseForIndent($bom->bom_no, '2026-12-20', '2027-01-10', auth()->user());
        $this->assertSame('live', $this->boms->find($bom->bom_no)->stage);
    }

    public function test_progress_remarks_and_history(): void
    {
        $no = $this->draft();
        $this->boms->setProgress($no, ['done_body' => true, 'done_trim' => true]);
        $bom = $this->boms->find($no);
        $this->assertSame([true, true, false, false], [(bool) $bom->done_body, (bool) $bom->done_trim, (bool) $bom->done_actuator, (bool) $bom->done_accessories]);
        $this->boms->setRemarks($no, '  Paint as per customer spec  ');
        $this->assertSame('Paint as per customer spec', $this->boms->find($no)->remarks);

        $this->boms->issueForChecking($no, auth()->user());
        $this->refused('bom', fn () => $this->boms->setProgress($no, []));
        $this->boms->returnForCorrection($no, 'Wrong gasket', auth()->user());
        $this->assertSame(['issued', 'returned'], $this->boms->history($no)->pluck('event')->all());
        $this->assertSame('Wrong gasket', $this->boms->history($no)->last()->note);
    }

    public function test_the_screens_hold_amend_and_print(): void
    {
        $no = $this->live();
        $screen = Livewire::test(AssemblyBomForm::class, ['bomNo' => $no])->assertSee('Released')->call('amend')->assertHasErrors('amend_type');
        $screen->set('amendType', 'A')->call('amend')->assertHasErrors('amend_category');
        $screen->call('hold')->assertHasNoErrors()->assertSee('On hold for the manufacturing process')->set('remarks', 'Customer asked to wait')->call('saveRemarks')->assertSee('Remarks updated.');
        $screen->set('amendType', 'B')->set('amendCategory', '1')->call('amend')->assertRedirect(route('bom.assembly.show', "{$no}-01"));

        $this->get(route('bom.assembly.print', $no))->assertOk()->assertSee('Bill of Materials')->assertSee($no)->assertSee('BODY')->assertSee('Customer asked to wait');
        $this->get(route('bom.assembly.print', 'NOPE'))->assertNotFound();
        Livewire::test(AssemblyBomList::class)->assertSee('Superseded');
    }

    public function test_the_list_starts_a_spare_bom(): void
    {
        $this->serial('SP-1', '260002EX', ['spare' => true, 'tag_no' => 'SPARE-PLUG']);
        Livewire::test(AssemblyBomList::class)->call('createSpare')->assertHasErrors('spareSerial')->assertSee('SP-1')
            ->set('spareSerial', 'SP-1')->call('createSpare')->assertRedirect();
        $this->assertSame('released', DB::table('bom_assemblies')->where('serial_no', 'SP-1')->value('stage'));
    }

    public function test_reports(): void
    {
        $no = $this->live();
        $new = $this->boms->amend($no, auth()->user(), 'A', '5')->bom_no;
        $this->boms->addLine($new, 'GASKET', 2, 'B');
        $this->boms->addLine($new, 'NEW-PART', 1, null);
        DB::table('bom_assembly_lines')->where('bom_no', $new)->where('part_number', 'BODY')->update(['qty' => 2]);
        $reports = app(BomReportService::class);

        $status = $reports->run('status', ['from' => '2026-01-01'])['rows'];
        $this->assertSame(['Type A - BOM Error', 'Draft'], [$status->firstWhere('bom', $new)['amend'], $status->firstWhere('bom', $new)['stage']]);
        $this->assertSame(['BODY' => 'Qty changed', 'GASKET' => 'Added', 'NEW-PART' => 'Added'], $reports->run('changes', [])['rows']->pluck('change', 'part')->all());
        $this->assertSame(['NEW-PART' => 'Part number not approved'], $reports->run('incomplete', [])['rows']->pluck('reason', 'part')->all());
        $this->assertSame(1.0, $reports->run('usage', ['wo' => '260001'])['rows']->firstWhere('part', 'BODY')['qty']);
        $this->assertSame(['BODY', 'GASKET', 'NEW-PART'], $reports->run('lines', ['state' => 'draft'])['rows']->pluck('part')->all());

        foreach (array_keys(BomReportService::REPORTS) as $report) {
            Livewire::test(BomReports::class)->set('report', $report)->assertOk();
        }
        $this->get(route('bom.reports'))->assertOk();
    }

    public function test_old_history_imports_and_reruns_cleanly(): void
    {
        $no = $this->live();
        $dir = storage_path('framework/testing/bomhistory');
        @mkdir($dir, 0777, true);
        file_put_contents("{$dir}/BOMchecked.csv", "BomNum,BOMreleasetocheckby,BOMreleasetocheckdt,BOMcheckedby,BOMcheckeddt\n{$no},E1,2023-05-01 10:00:00,E2,2023-05-02 11:00:00\n");
        file_put_contents("{$dir}/BOMAmenddetails.csv", "BomNum,AmendEmpCode,AmendDate\n{$no},E3,2023-06-01 09:00:00\nB9999999,E3,2023-06-01 09:00:00\n");
        file_put_contents("{$dir}/BOMHolddetails.csv", "BomNum,HoldEmpCode,HoldDate\n{$no},E4,2023-07-10 15:46:00\n");
        file_put_contents("{$dir}/BOMMasterFlags.csv", "BomNum,rm,tr,act,acc,automation,Remarks,category,amend_remarks,amdb\n{$no},1,1,0,1,20,Old note,5,,0\n");
        foreach ([1, 2] as $run) {
            $this->artisan('bom:import-old-history', ['folder' => $dir])->assertSuccessful();
        }
        $bom = $this->boms->find($no);
        $this->assertSame([true, true, false, true, 'Old note', '5', 'E4'], [(bool) $bom->done_body, (bool) $bom->done_trim, (bool) $bom->done_actuator, (bool) $bom->done_accessories, $bom->remarks, $bom->amend_category, $bom->held_by_code]);
        $this->assertSame(4, DB::table('bom_events')->where('note', 'like', 'Old ERP%')->count());
        array_map('unlink', glob("{$dir}/*.csv"));
    }
}

<?php

namespace Tests\Feature\Bom;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Bom\Livewire\AssemblyBomForm;
use Modules\Bom\Livewire\AssemblyBomList;
use Modules\Bom\Services\AssemblyBomService;
use Modules\Mrp\Services\MrpRunner;
use Tests\TestCase;

class AssemblyBomTest extends TestCase
{
    use RefreshDatabase;

    private AssemblyBomService $boms;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-06 10:00:00');
        foreach (['BODY' => 'approved', 'CASTING' => 'approved', 'GASKET' => 'approved', 'NEW-PART' => 'requested', 'KIT' => 'approved', 'BOLT' => 'approved'] as $part => $status) {
            DB::table('bom_part_numbers')->insert(['part_number' => $part, 'description' => "{$part} item", 'uom' => 'Each', 'approval_status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('bom_tree_items')->insert(['tree_no' => 'TREE1', 'parent_part_number' => 'BODY', 'child_part_number' => 'CASTING', 'qty' => 1, 'part_type' => 'P', 'order_by' => 1, 'lead_days' => 0]);
        DB::table('bom_cluster_items')->insert(['cluster_no' => 'CLUSTER1', 'parent_part_number' => 'KIT', 'child_part_number' => 'BOLT', 'qty' => 4, 'part_type' => 'P', 'order_by' => 1, 'lead_days' => 0]);
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260001EX', 'serial_no' => 'S-1', 'tag_no' => 'FV-1', 'qty' => 1, 'status' => 0, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured']);
        $this->loginAs($this->userWith('bom.assembly.view', 'bom.assembly.create', 'bom.assembly.check', 'bom.assembly.plan'));
        $this->boms = app(AssemblyBomService::class);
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

    private function liveBom(): string
    {
        $no = $this->boms->create(1, 'S-1', auth()->user())->bom_no;
        $this->boms->addLine($no, 'BODY', 1, 'A');
        $this->boms->issueForChecking($no, auth()->user());
        $this->boms->release($no, auth()->user());
        $this->boms->releaseForIndent($no, '2026-12-01', '2026-12-20', auth()->user());

        return $no;
    }

    public function test_lines_know_their_type_and_clusters_are_expanded(): void
    {
        $no = $this->boms->create(1, 'S-1', auth()->user())->bom_no;
        $this->assertSame('B2600001', $no);
        $this->boms->addLine($no, 'BODY', 1, 'A');
        $this->boms->addLine($no, 'KIT', 2, 'D');
        $this->boms->addLine($no, 'GASKET', 3, null);
        $this->assertSame(['BODY' => 'M', 'KIT' => 'X', 'GASKET' => 'P'], DB::table('bom_assembly_lines')->where('bom_no', $no)->pluck('part_type', 'part_number')->all());
        $this->assertSame('BOLT', DB::table('bom_assembly_cluster_lines')->where('bom_no', $no)->value('part_number'));
        $this->refused('line.part_number', fn () => $this->boms->addLine($no, 'GASKET', 1, null));
        $this->refused('line.part_number', fn () => $this->boms->addLine($no, 'UNKNOWN', 1, null));
        $this->refused('serial', fn () => $this->boms->create(1, 'S-1', auth()->user()));
    }

    public function test_checking_and_release_rules(): void
    {
        $no = $this->boms->create(1, 'S-1', auth()->user())->bom_no;
        $this->refused('bom', fn () => $this->boms->issueForChecking($no, auth()->user()));   // no lines
        $this->boms->addLine($no, 'NEW-PART', 1, null);
        $this->refused('bom', fn () => $this->boms->release($no, auth()->user()));            // not issued
        $this->boms->issueForChecking($no, auth()->user());
        $this->refused('bom', fn () => $this->boms->addLine($no, 'GASKET', 1, null));         // locked while checking
        $this->refused('bom', fn () => $this->boms->release($no, auth()->user()));            // part not approved
        $this->refused('reason', fn () => $this->boms->returnForCorrection($no, ' '));
        $this->boms->returnForCorrection($no, 'Part not approved');
        $this->assertSame('draft', $this->boms->find($no)->stage);
        $this->refused('bom', fn () => $this->boms->releaseForIndent($no, '2026-12-01', '2026-12-20', auth()->user()));
    }

    public function test_a_live_bom_does_not_raise_an_assembly_order_by_itself(): void
    {
        $this->liveBom();
        $this->assertSame(0, DB::table('str_issue_orders')->count());
    }

    public function test_a_live_bom_reaches_mrp_and_an_amendment_replaces_it_only_when_released(): void
    {
        $no = $this->liveBom();
        $bom = $this->boms->find($no);
        $this->assertSame(['live', 2, 2], [$bom->stage, (int) $bom->status, (int) $bom->process_status]);
        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(1.0, (float) DB::table('mrp_shortages')->where('serial_no', 'S-1')->where('part_number', 'BODY')->value('to_order'));
        $this->assertSame(1.0, (float) DB::table('mrp_shortages')->where('serial_no', 'S-1')->where('part_number', 'CASTING')->value('to_order'));

        // Amendment: the old BOM keeps planning until the new one goes live
        $new = $this->boms->amend($no, auth()->user(), 'A', '5')->bom_no;
        $this->assertSame("{$no}-01", $new);
        $this->refused('bom', fn () => $this->boms->amend($no, auth()->user(), 'A', '5'));
        $this->boms->addLine($new, 'GASKET', 2, 'B');
        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(0, DB::table('mrp_shortages')->where('part_number', 'GASKET')->count());

        $this->boms->issueForChecking($new, auth()->user());
        $this->boms->release($new, auth()->user());
        $this->boms->releaseForIndent($new, '2026-12-05', '2026-12-25', auth()->user());
        $this->assertSame(['superseded', 4], [$this->boms->find($no)->stage, (int) $this->boms->find($no)->process_status]);
        app(MrpRunner::class)->run(1, 'test');
        $this->assertSame(2.0, (float) DB::table('mrp_shortages')->where('part_number', 'GASKET')->value('to_order'));
        $this->assertSame(1, DB::table('mrp_shortages')->where('part_number', 'BODY')->count());     // once, from the new BOM only
        $this->assertSame('2026-12-05', DB::table('mrp_serials')->where('serial_no', 'S-1')->value('assembly_date'));
    }

    public function test_copy_and_screens(): void
    {
        $no = $this->liveBom();
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => '260001EX', 'serial_no' => 'S-2', 'qty' => 1, 'status' => 0, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured']);
        $this->get(route('bom.assembly.index'))->assertOk();

        Livewire::test(AssemblyBomList::class)->assertSee('S-2')->call('create')->assertHasErrors('serial')
            ->set('serial', 'S-2')->set('copyFrom', $no)->call('create')->assertRedirect();
        $copy = DB::table('bom_assemblies')->where('serial_no', 'S-2')->value('bom_no');
        $this->assertSame('BODY', DB::table('bom_assembly_lines')->where('bom_no', $copy)->value('part_number'));

        $this->get(route('bom.assembly.show', $copy))->assertOk()->assertSee('BODY');
        Livewire::test(AssemblyBomForm::class, ['bomNo' => $copy])->set('line.part_number', 'GASKET')->set('line.qty', '2')->call('addLine')->assertHasNoErrors()->assertSee('GASKET')
            ->call('issue')->assertSee('Issued for checking')->call('release')->assertSee('released for manufacturing')
            ->set('assemblyDate', '2026-12-02')->set('exWorksDate', '2026-12-01')->call('releaseForIndent')->assertHasErrors('ex_works_date')
            ->set('exWorksDate', '2026-12-21')->call('releaseForIndent')->assertHasNoErrors()->assertSee('next MRP run');
        $this->assertSame('GASKET', Livewire::test(AssemblyBomForm::class, ['bomNo' => $copy])->instance()->searchParts('GASK')[0]['value']);
    }
}

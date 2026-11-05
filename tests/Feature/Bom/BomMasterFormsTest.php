<?php

namespace Tests\Feature\Bom;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Bom\Livewire\MasterApprovals;
use Modules\Bom\Livewire\MasterForm;
use Modules\Bom\Livewire\MasterList;
use Modules\Bom\Livewire\MasterView;
use Tests\TestCase;

/** Create and modify BOM masters with the desktop numbering and checks. */
class BomMasterFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = $this->userWith(...array_keys(config('fcc_permissions.bom')));
        $user->forceFill(['empcode' => 'EMP0001'])->save();
        $this->loginAs($user);

        $ref = fn (string $list, string $code, string $name, array $extra = []) => DB::table('bom_reference_values')->insert(
            ['list' => $list, 'code' => $code, 'name' => $name, 'extra' => $extra ? json_encode($extra) : null, 'created_at' => now(), 'updated_at' => now()]);
        $ref('part_group', '7', 'Other parts');
        $ref('component_table', '1171', 'Parallel pin', ['MasterTableComponent' => ['componentgroup' => 'P/C Other parts', 'parttype' => 'P']]);
        $ref('component_table', '1001', 'Globe body RM', ['MasterTableComponent' => ['componentgroup' => 'P/C Body/Bonnet', 'parttype' => 'M']]);
        $ref('resource_table', 'R02', 'IT', ['Resourcecategorymaster' => ['resource_category' => 'Infrastructure']]);
        $ref('customer', 'K1', 'KONZEPT Energy');
        $ref('material_flag', 'M01', 'Body/Bonnet-P/Part', ['MaterialFlagMaster' => ['parttype' => 'P']]);
        $ref('material_flag', 'MR11', 'Trims-A/Part', ['MaterialFlagMaster' => ['parttype' => 'A']]);
        foreach (['A' => 'Assembly', 'M' => 'Manufactured', 'P' => 'Purchased', 'X' => 'Phantom'] as $c => $n) {
            $ref('part_type', $c, $n);
        }

        // Existing records the numbers continue from
        $this->row('bom_part_codes', ['part_code' => '1171003', 'pin' => '7', 'key_number' => '1171', 'running_number' => '003', 'part_type' => 'P', 'uom' => 'Each', 'description' => 'Pin']);
        $this->row('bom_part_codes', ['part_code' => 'R2500000465', 'kind' => 'R', 'pin' => 'R07', 'part_type' => 'P', 'description' => 'Scrap']);
        $this->row('bom_part_codes', ['part_code' => 'K1000000035', 'kind' => 'C', 'pin' => 'K1', 'key_number' => '01', 'part_type' => 'A', 'description' => 'CPN']);
        $this->row('bom_material_codes', ['mat_code' => 'M01173', 'material_flag' => 'M01', 'description' => 'A351 CF3']);
        $this->row('bom_material_codes', ['mat_code' => 'M04010', 'material_flag' => 'MR10', 'description' => 'Trim M/C 410']);
    }

    private function row(string $table, array $values): int
    {
        return DB::table($table)->insertGetId($values + ['approval_status' => 'approved', 'created_by_code' => 'EMP0099', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function partCodeForm(array $form): Testable
    {
        $component = Livewire::test(MasterForm::class, ['master' => 'part-codes']);
        foreach ($form as $field => $value) {
            $component->set("form.{$field}", $value);
        }

        return $component;
    }

    public function test_product_part_code_is_key_plus_running_number_plus_extensions(): void
    {
        $this->partCodeForm(['part_group' => '7'])
            ->assertSee('1171 - Parallel pin')->assertDontSee('Globe body RM')       // component tables of the chosen part group
            ->set('form.component_table', '1171')->assertSet('form.part_type', 'P')  // part type from the component table
            ->set('form.ext1', '01')->assertSee('1171004/01')
            ->set('form.description', 'Parallel pin, 10 x 40')
            ->call('save')->assertHasNoErrors()->assertRedirect();

        $pc = DB::table('bom_part_codes')->where('part_code', '1171004/01')->first();
        $this->assertSame(['7', '1171', '004', '1171004/01', 'awaiting', 'EMP0001'], [$pc->pin, $pc->key_number, $pc->running_number, $pc->suggested_part_code, $pc->approval_status, $pc->created_by_code]);
        $this->assertSame(['prc_code' => 'P', 'ext1' => '01'], json_decode($pc->extra, true)['PartCodeMaster']);
    }

    public function test_resource_and_customer_part_numbers_have_their_own_pages(): void
    {
        $page = function (string $master, array $form) {
            $component = Livewire::test(MasterForm::class, ['master' => $master]);
            foreach ($form as $field => $value) {
                $component->set("form.{$field}", $value);
            }

            return $component;
        };

        $page('resource-codes', ['resource_table' => 'R02', 'description' => 'Pen drive', 'part_type' => 'P'])
            ->assertSet('form.kind', 'resource')->assertDontSee('Part group *')->call('save')->assertHasNoErrors()->assertRedirectContains('/bom/resource-codes/');
        $yy = now()->format('y');
        $this->assertSame(['R', 'R02'], array_values((array) DB::table('bom_part_codes')->where('part_code', "R{$yy}00000001")->first(['kind', 'pin'])));

        $page('customer-codes', ['customer' => 'K1', 'customer_part_no' => 'KZ-VLV-889', 'description' => 'Repair valve', 'part_type' => 'A'])
            ->assertSet('form.kind', 'customer')->assertSee('K1000000036')->call('save')->assertHasNoErrors();
        $this->assertSame(['C', 'KZ-VLV-889'], array_values((array) DB::table('bom_part_codes')->where('part_code', 'K1000000036')->first(['kind', 'suggested_part_code'])));

        // Each list shows its own kind only
        Livewire::test(MasterList::class, ['master' => 'part-codes'])->assertSee('1171003')->assertDontSee('R2500000465')->assertDontSee('K1000000035');
        Livewire::test(MasterList::class, ['master' => 'resource-codes'])->assertSee('R2500000465')->assertSee("R{$yy}00000001")->assertDontSee('1171003');
        Livewire::test(MasterList::class, ['master' => 'customer-codes'])->assertSee('KZ-VLV-889')->assertSee('K1000000035')->assertDontSee('R2500000465');
        $this->get(route('bom.resource-codes'))->assertOk()->assertSee('Resource Part Numbers');
        $this->get(route('bom.create', 'customer-codes'))->assertOk();
    }

    public function test_material_codes_take_the_category_prefix(): void
    {
        Livewire::test(MasterForm::class, ['master' => 'material-codes'])
            ->set('form.category', 'M01')->assertSee('M01174')
            ->set('form.description', 'ASTM A216 WCB')->set('form.nace', '1')
            ->call('save')->assertHasNoErrors();
        $m = DB::table('bom_material_codes')->where('mat_code', 'M01174')->first();
        $this->assertSame(['M01', 'P', '1', 'awaiting'], [$m->material_flag, $m->part_type, $m->nace, $m->approval_status]);

        // Trims assembly (MR11 -> M05) needs the trims M/C codes it is made of
        Livewire::test(MasterForm::class, ['master' => 'material-codes'])
            ->set('form.category', 'MR11')->assertSee('M05001')->set('form.description', 'Trim assy')
            ->call('save')->assertHasErrors('form.sub_material_code1')
            ->set('form.sub_material_code1', 'M04010')->call('save')->assertHasNoErrors();
        $this->assertSame('M04010', DB::table('bom_material_codes')->where('mat_code', 'M05001')->value('sub_material_code1'));
    }

    public function test_part_number_from_part_code_material_code_and_batch_code(): void
    {
        DB::table('bom_batch_codes')->insert(['batch_code' => 'P0006', 'revision_no' => '1', 'sno' => 1, 'description' => 'PED', 'created_at' => now(), 'updated_at' => now()]);
        $form = fn () => Livewire::test(MasterForm::class, ['master' => 'part-numbers'])
            ->set('form.part_code', '1171003')->assertSet('form.part_type', 'P')->assertSet('form.uom', 'Each')
            ->set('form.mat_code', 'M01173')->assertSet('form.description', 'Pin A351 CF3')
            ->set('form.estimated_cost', 120)->set('form.batch_size', 10)->set('form.recommended_stock', 5);

        $form()->set('form.part_type', 'M')->call('save')->assertHasErrors('form.part_type');            // must match the part code
        $form()->set('form.part_category', '1')->call('save')->assertHasErrors('form.special_remarks');  // special needs remarks
        $form()->set('form.batch_code', 'P0006')->assertSee('1171003-M01173-P0006')->call('save')->assertHasNoErrors();
        $form()->set('form.batch_code', 'P0006')->call('save')->assertHasErrors('form.part_code');       // already exists

        $pn = DB::table('bom_part_numbers')->where('part_number', '1171003-M01173-P0006')->first();
        $this->assertSame(['1171003', 'M01173', 'P0006', 'awaiting'], [$pn->part_code, $pn->mat_code, $pn->batch_code, $pn->approval_status]);

        // The creator cannot approve it; another user can
        Livewire::test(MasterView::class, ['master' => 'part-numbers', 'recordId' => $pn->id])->call('approve')->assertHasErrors('approval');
        $this->loginAs($this->userWith('bom.masters.view', 'bom.masters.approve'));
        Livewire::test(MasterView::class, ['master' => 'part-numbers', 'recordId' => $pn->id])->call('approve')->assertHasNoErrors();
    }

    public function test_modifying_an_approved_record_sends_it_back_for_approval(): void
    {
        $id = DB::table('bom_part_codes')->where('part_code', '1171003')->value('id');
        Livewire::test(MasterList::class, ['master' => 'part-codes'])->assertSee(route('bom.edit', ['master' => 'part-codes', 'id' => $id]), false);

        Livewire::test(MasterForm::class, ['master' => 'part-codes', 'recordId' => $id])
            ->assertSet('form.description', 'Pin')->set('form.description', 'Parallel pin 8 x 30')->call('save')->assertHasNoErrors();

        $pc = DB::table('bom_part_codes')->find($id);
        $this->assertSame(['1171003', 'Parallel pin 8 x 30', 'awaiting', 'EMP0001'], [$pc->part_code, $pc->description, $pc->approval_status, $pc->modified_by_code]);
    }

    public function test_batch_code_revisions_are_kept(): void
    {
        Livewire::test(MasterForm::class, ['master' => 'batch-codes'])->assertSee('P0001')
            ->set('items.0.description', 'Project requirement 260101EX')->call('save')->assertHasNoErrors();
        $id = DB::table('bom_batch_codes')->where('batch_code', 'P0001')->value('id');

        Livewire::test(MasterForm::class, ['master' => 'batch-codes', 'recordId' => $id])
            ->assertSet('items.0.description', 'Project requirement 260101EX')
            ->call('addItem')->set('items.1.description', 'PED category III')->call('save')->assertHasNoErrors();

        $this->assertSame([['1', 1], ['2', 1], ['2', 2]], DB::table('bom_batch_codes')->where('batch_code', 'P0001')->orderBy('id')->get()->map(fn ($r) => [$r->revision_no, $r->sno])->all());
    }

    public function test_tree_and_cluster_rules(): void
    {
        foreach (['PN-ASSY' => 'A', 'PN-BODY' => 'M', 'PN-PIN' => 'P', 'PN-KIT' => 'X'] as $pn => $type) {
            $this->row('bom_part_numbers', ['part_number' => $pn, 'part_type' => $type, 'description' => $pn]);
        }
        Livewire::test(MasterForm::class, ['master' => 'trees'])->assertSee('TREEA0001');
        $tree = fn () => Livewire::test(MasterForm::class, ['master' => 'trees']);

        $tree()->set('parent', 'PN-PIN')->set('items.0.child_part_number', 'PN-BODY')->call('save')->assertHasErrors('parent'); // top must be M or A
        $tree()->set('parent', 'PN-ASSY')->set('items.0.child_part_number', 'PN-ASSY')->call('save')->assertHasErrors('items.0.child_part_number');
        $tree()->set('parent', 'PN-ASSY')->set('items.0.child_part_number', 'PN-BODY')->call('addItem')
            ->set('items.1.child_part_number', 'PN-BODY')->call('save')->assertHasErrors('items.1.child_part_number');            // added twice
        $tree()->set('parent', 'PN-ASSY')->set('items.0.child_part_number', 'PN-BODY')->set('items.0.qty', 2)->call('addItem')
            ->set('items.1.child_part_number', 'PN-PIN')->set('items.1.qty', 4)->call('save')->assertHasNoErrors();
        $this->assertSame(['PN-BODY' => '2.0000', 'PN-PIN' => '4.0000'], DB::table('bom_tree_items')->where('tree_no', 'TREEA0001')->pluck('qty', 'child_part_number')->map(fn ($q) => number_format((float) $q, 4, '.', ''))->all());
        $tree()->set('parent', 'PN-ASSY')->set('items.0.child_part_number', 'PN-PIN')->call('save')->assertHasErrors('parent');  // one tree per part

        // Modify the tree: rows replaced, same number
        $itemId = DB::table('bom_tree_items')->where('tree_no', 'TREEA0001')->value('id');
        Livewire::test(MasterForm::class, ['master' => 'trees', 'recordId' => $itemId])->assertSet('parent', 'PN-ASSY')
            ->call('removeItem', 1)->call('save')->assertHasNoErrors();
        $this->assertSame(['PN-BODY'], DB::table('bom_tree_items')->where('tree_no', 'TREEA0001')->pluck('child_part_number')->all());

        Livewire::test(MasterForm::class, ['master' => 'clusters'])->set('parent', 'PN-ASSY')->set('items.0.child_part_number', 'PN-PIN')
            ->call('save')->assertHasErrors('parent')                                                                             // cluster top must be X
            ->set('parent', 'PN-KIT')->call('save')->assertHasNoErrors();
        $this->assertTrue(DB::table('bom_cluster_items')->where(['cluster_no' => 'CLUSTER1', 'parent_part_number' => 'PN-KIT'])->exists());
    }

    public function test_approval_list_approves_and_returns_awaiting_codes(): void
    {
        $a = $this->row('bom_part_codes', ['part_code' => '1171010', 'description' => 'Pin A', 'approval_status' => 'awaiting']);
        $b = $this->row('bom_part_codes', ['part_code' => '1171011', 'description' => 'Pin B', 'approval_status' => 'awaiting']);
        $c = $this->row('bom_part_codes', ['part_code' => '1171012', 'description' => 'Pin C', 'approval_status' => 'awaiting']);
        $mine = $this->row('bom_part_numbers', ['part_number' => '1171010-M01173', 'description' => 'Mine', 'approval_status' => 'awaiting', 'created_by_code' => 'EMP0001']);

        // The list's Approval button shows how many are waiting; the Import button is gone
        Livewire::test(MasterList::class, ['master' => 'part-codes'])
            ->assertSee(route('bom.approvals', ['master' => 'part-codes']), false)->assertDontSee(route('bom.import'), false);

        $page = Livewire::test(MasterApprovals::class)
            ->assertSee('1171010')->assertSee('1171011')->assertDontSee('Parallel')   // only awaiting codes
            ->call('approve', $a)->assertSee('Approved: 1171010.')
            ->call('startReturn', $b)->call('confirmReturn')->assertHasErrors('reason')
            ->set('reason', 'Wrong component table')->call('confirmReturn')->assertSee('1171011 returned for correction.')
            ->set('selected', [$c])->call('approveSelected')->assertSee('Approved: 1171012.');
        $this->assertSame(['approved', 'returned', 'approved'], DB::table('bom_part_codes')->whereIn('id', [$a, $b, $c])->orderBy('id')->pluck('approval_status')->all());
        $this->assertSame('Wrong component table', DB::table('bom_part_codes')->find($b)->return_reason);

        // Part numbers: the creator cannot approve their own
        $page->set('master', 'part-numbers')->assertSee('1171010-M01173')
            ->set('selected', [$mine])->call('approveSelected')->assertSee('Same user cannot approve the part number.');
        $this->assertSame('awaiting', DB::table('bom_part_numbers')->find($mine)->approval_status);

        $this->loginAs($this->userWith('bom.masters.view'));
        $this->get(route('bom.approvals'))->assertForbidden();
    }

    public function test_view_only_users_cannot_create_or_modify(): void
    {
        $this->loginAs($this->userWith('bom.masters.view'));
        Livewire::test(MasterList::class, ['master' => 'part-codes'])->assertSee('1171003')->assertDontSee('/edit', false);
        $this->get(route('bom.create', 'part-codes'))->assertForbidden();
        $this->get(route('bom.edit', ['master' => 'part-codes', 'id' => 1]))->assertForbidden();
    }
}

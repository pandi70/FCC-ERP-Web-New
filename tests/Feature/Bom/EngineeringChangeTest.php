<?php

namespace Tests\Feature\Bom;

use App\Models\User;
use App\Support\UnitContext;
use Database\Seeders\DemoBomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Bom\Livewire\Dars;
use Modules\Bom\Livewire\EcoForm;
use Modules\Bom\Livewire\EcoList;
use Modules\Bom\Services\DarService;
use Modules\Bom\Services\EcoService;
use Tests\TestCase;

class EngineeringChangeTest extends TestCase
{
    use RefreshDatabase;

    private EcoService $ecos;

    private User $raiser;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 10:00:00');
        $now = now();
        DB::table('bom_documents')->insert([
            ['ref_document' => 'DRG-1', 'issue_no' => 2, 'description' => 'Plug drawing', 'status' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['ref_document' => 'DRG-NEW', 'issue_no' => 0, 'description' => 'Not issued', 'status' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['ref_document' => 'DRG-REL', 'issue_no' => 0, 'description' => 'Released at 0', 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['ref_document' => 'PTS-1', 'issue_no' => 4, 'description' => 'Material spec', 'status' => 2, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('bom_part_codes')->insert([
            ['part_code' => 'PC-PLUG', 'description' => 'Plug', 'ref_document' => 'DRG-1', 'issue_no' => 2, 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now],
            ['part_code' => 'PC-OTHER', 'description' => 'Other', 'ref_document' => 'DRG-9', 'issue_no' => 1, 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('bom_material_codes')->insert(['mat_code' => 'M-316', 'description' => 'SS316 bar', 'ref_docs' => 'PTS-1', 'issue_no' => 4, 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('bom_part_numbers')->insert(['part_number' => 'PLUG-1', 'part_code' => 'PC-PLUG', 'mat_code' => 'M-316', 'description' => 'Plug 2in', 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('str_stock')->insert(['unit' => 1, 'part_number' => 'PLUG-1', 'on_hand' => 5, 'created_at' => $now, 'updated_at' => $now]);
        $this->raiser = $this->userWith('bom.eco.view', 'bom.eco.raise', 'bom.eco.accept', 'bom.dar.raise', 'bom.dar.approve');
        $this->raiser->forceFill(['empcode' => 'E-RAISE'])->save();
        $this->approver = $this->userWith('bom.eco.view', 'bom.eco.approve');
        $this->approver->forceFill(['empcode' => 'E-APPROVE'])->save();
        $this->loginAs($this->raiser);
        app(UnitContext::class)->set(1);
        $this->ecos = app(EcoService::class);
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

    private function purchaseOrder(): int
    {
        $supplier = DB::table('pur_suppliers')->insertGetId(['code' => 'S1', 'name' => 'Alpha', 'address' => 'x', 'city' => 'y', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('pur_orders')->insertGetId(['unit' => 1, 'po_no' => 'P1', 'base_no' => 'P1', 'po_date' => '2026-11-01', 'po_type' => 0, 'supplier_id' => $supplier, 'quote_ref' => 'Q', 'currency_id' => 1, 'status' => 'open', 'approval_status' => 'approved',
            'ship_company' => 'F', 'ship_address1' => 'a', 'ship_address2' => 'b', 'ship_city' => 'c', 'ship_state' => 'd', 'ship_pincode' => '1', 'ship_country' => 'I', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function request(array $changes = []): string
    {
        return $this->ecos->request($changes + ['eco_type' => 'A', 'doc_type' => 2, 'doc_no' => 'DRG-1', 'part_reference' => 'PC-PLUG', 'request_text' => 'Seat angle 30 deg'], $this->raiser)->eco_no;
    }

    private function prepared(): string
    {
        $no = $this->request();
        $this->ecos->decide($no, true, true, null, $this->raiser);
        $this->ecos->saveEco($no, ['change_text' => 'Seat angle 30 degrees', 'change_category' => 1, 'customer_approval' => '0', 'impact_supplied' => '1'], ['PC-PLUG' => true], $this->raiser);

        return $no;
    }

    public function test_a_request_is_numbered_and_checks_its_document(): void
    {
        $this->assertSame('ECO26A0001', $this->request());
        $this->assertSame(2, (int) $this->ecos->find('ECO26A0001')->issue_no);
        $this->refused('request.doc_no', fn () => $this->request());                                   // same document and issue already open
        $this->refused('request.doc_no', fn () => $this->request(['doc_no' => 'DRG-NEW']));             // never issued
        $this->refused('request.doc_no', fn () => $this->request(['doc_no' => 'NOPE']));
        $this->refused('request.doc_type', fn () => $this->request(['doc_type' => 99]));
        $this->refused('request.part_reference', fn () => $this->request(['doc_no' => 'DRG-REL', 'part_reference' => '']));
        $this->refused('request.request_text', fn () => $this->request(['doc_no' => 'DRG-REL', 'request_text' => ' ']));
        $this->assertSame('ECO26A0002', $this->request(['doc_no' => 'DRG-REL']));                     // issue 0 but released
    }

    public function test_accepting_needs_interchangeability_and_rejecting_a_reason(): void
    {
        $no = $this->request();
        $this->refused('interchangeable', fn () => $this->ecos->decide($no, true, null, null, $this->raiser));
        $this->refused('interchangeable', fn () => $this->ecos->decide($no, true, false, null, $this->raiser));
        $this->refused('reason', fn () => $this->ecos->decide($no, false, false, null, $this->raiser));
        $this->ecos->decide($no, false, false, 1, $this->raiser);
        $this->assertSame('rejected', EcoService::status($this->ecos->find($no)));
        $this->refused('eco', fn () => $this->ecos->decide($no, true, true, null, $this->raiser));
        $this->assertSame('ECO26A0002', $this->request());                                             // a rejected request frees the document again
    }

    public function test_the_eco_lists_the_codes_its_document_governs(): void
    {
        $no = $this->request();
        $this->refused('eco', fn () => $this->ecos->saveEco($no, [], [], $this->raiser));               // not accepted yet
        $this->ecos->decide($no, true, true, null, $this->raiser);
        $this->assertSame(['PC-PLUG'], $this->ecos->documentCodes($no)->pluck('code')->all());
        $this->refused('eco.change_category', fn () => $this->ecos->saveEco($no, ['change_text' => 'x'], [], $this->raiser));
        $this->refused('eco.customer_approval', fn () => $this->ecos->saveEco($no, ['change_text' => 'x', 'change_category' => 1], [], $this->raiser));
        $this->ecos->saveEco($no, ['change_text' => 'x', 'change_category' => 1, 'customer_approval' => '0', 'impact_supplied' => '0'], ['PC-PLUG' => true], $this->raiser);
        $this->assertTrue((bool) DB::table('bom_eco_codes')->where('eco_no', $no)->value('shipped_recall'));

        $pts = $this->request(['doc_type' => 3, 'doc_no' => 'PTS-1', 'part_reference' => 'M-316']);
        $this->ecos->decide($pts, true, true, null, $this->raiser);
        $this->assertSame(['M-316'], $this->ecos->documentCodes($pts)->pluck('code')->all());
    }

    public function test_approval_moves_the_document_and_its_codes_to_the_next_issue(): void
    {
        $no = $this->prepared();
        $this->refused('eco', fn () => $this->ecos->approve($no, $this->approver));                    // not issued for approval
        $this->ecos->issue($no);
        $this->refused('eco', fn () => $this->ecos->approve($no, $this->raiser));                      // the one who prepared it
        $this->ecos->returnForCorrection($no, $this->approver);
        $this->assertSame('draft', EcoService::status($this->ecos->find($no)));
        $this->ecos->issue($no);
        $this->ecos->approve($no, $this->approver);

        $this->assertSame(['approved', 3], [EcoService::status($this->ecos->find($no)), (int) $this->ecos->find($no)->new_issue_no]);
        $this->assertSame(3, (int) DB::table('bom_documents')->where('ref_document', 'DRG-1')->value('issue_no'));
        $this->assertSame(2, (int) DB::table('bom_document_revisions')->where('ref_document', 'DRG-1')->value('issue_no'));
        $this->assertSame(3, (int) DB::table('bom_part_codes')->where('part_code', 'PC-PLUG')->value('issue_no'));
        $this->assertSame(1, (int) DB::table('bom_part_codes')->where('part_code', 'PC-OTHER')->value('issue_no'));

        $this->refused('verify.remarks', fn () => $this->ecos->verify($no, '', true, $this->approver));
        $this->refused('verify.implemented', fn () => $this->ecos->verify($no, 'Checked on shop floor', null, $this->approver));
        $this->ecos->verify($no, 'Checked on shop floor', true, $this->approver);
        $this->assertSame('verified', EcoService::status($this->ecos->find($no)));
        $this->assertSame('ECO26A0002', $this->request());                                             // the new issue can take a new request
    }

    public function test_short_close(): void
    {
        $no = $this->prepared();
        $this->ecos->shortClose($no, $this->approver);
        $this->assertSame('short_closed', EcoService::status($this->ecos->find($no)));
        $this->refused('eco', fn () => $this->ecos->issue($no));
        $this->assertSame(2, (int) DB::table('bom_documents')->where('ref_document', 'DRG-1')->value('issue_no'));
    }

    public function test_change_management_needs_an_action_for_every_quantity_in_the_pipeline(): void
    {
        $no = $this->prepared();
        $po = $this->purchaseOrder();
        DB::table('pur_order_lines')->insert(['order_id' => $po, 'line_no' => 1, 'part_number' => 'PLUG-1', 'qty' => 10, 'received_qty' => 4, 'unit_value' => 100, 'total_value' => 1000, 'due_date' => '2026-12-20', 'created_at' => now(), 'updated_at' => now()]);

        $row = $this->ecos->pipeline($no, 1)->first();
        $this->assertSame(['PLUG-1', 6.0, 5.0, 0.0], [$row['part_number'], $row['uo'], (float) $row['stock'], (float) $row['wip']]);
        $this->refused('cm.PLUG-1.stock', fn () => $this->ecos->saveDispositions($no, 1, ['PLUG-1' => ['uo' => 4]], $this->raiser));
        $this->refused('cm.PLUG-1.stock', fn () => $this->ecos->saveDispositions($no, 1, ['PLUG-1' => ['uo' => 4, 'stock' => 4]], $this->raiser));   // cancel order is for open orders only
        $this->ecos->saveDispositions($no, 1, ['PLUG-1' => ['uo' => 4, 'stock' => 1]], $this->raiser);
        $d = DB::table('bom_eco_dispositions')->where('eco_no', $no)->first();
        $this->assertSame([6.0, 4, 5.0, 1, null], [(float) $d->uo_qty, (int) $d->uo_action, (float) $d->stock_qty, (int) $d->stock_action, $d->wip_action]);

        $this->ecos->issueDispositions($no);
        $this->refused('cm', fn () => $this->ecos->approveDispositions($no, $this->raiser));
        $this->ecos->approveDispositions($no, $this->approver);
        $this->assertNotNull($this->ecos->find($no)->cm_approved_at);
        $this->refused('cm', fn () => $this->ecos->saveDispositions($no, 1, [], $this->raiser));
    }

    public function test_a_deviation_is_raised_against_a_po_and_approved_twice(): void
    {
        $po = $this->purchaseOrder();
        DB::table('pur_order_lines')->insert(['order_id' => $po, 'line_no' => 1, 'part_number' => 'PLUG-1', 'qty' => 10, 'received_qty' => 0, 'unit_value' => 100, 'total_value' => 1000, 'due_date' => '2026-12-20', 'created_at' => now(), 'updated_at' => now()]);
        $dars = app(DarService::class);
        $ok = ['po_no' => 'P1', 'part_number' => 'PLUG-1', 'qty' => 2, 'deviation' => 'OD reads 49.69 against 49.88/50.12'];
        $this->refused('dar.po_no', fn () => $dars->raise(1, ['po_no' => 'NOPE'] + $ok, $this->raiser));
        $this->refused('dar.part_number', fn () => $dars->raise(1, ['part_number' => 'OTHER'] + $ok, $this->raiser));
        $this->refused('dar.grn_ref', fn () => $dars->raise(1, ['grn_ref' => 'GRN-X'] + $ok, $this->raiser));
        $this->refused('dar.qty', fn () => $dars->raise(1, ['qty' => 0] + $ok, $this->raiser));
        $this->refused('dar.deviation', fn () => $dars->raise(1, ['deviation' => ''] + $ok, $this->raiser));
        $this->assertSame('DAR2610001', $dars->raise(1, $ok, $this->raiser));

        $id = (int) DB::table('bom_dars')->value('id');
        $this->refused('decision', fn () => $dars->decide($id, 2, true, 'Fine', $this->raiser));
        $this->refused('decision', fn () => $dars->decide($id, 1, true, str_repeat('x', 76), $this->raiser));
        $this->refused('decision', fn () => $dars->decide($id, 1, null, 'Fine', $this->raiser));
        $dars->decide($id, 1, true, 'Within tolerance stack-up', $this->raiser);
        $this->refused('decision', fn () => $dars->decide($id, 1, true, 'Again', $this->raiser));

        Livewire::test(Dars::class)->assertSee('DAR2610001')->call('choose', $id)->set('decision', '0')->set('remarks', 'Not acceptable')->call('decide')->assertHasNoErrors()->assertSee('approval 2 saved');
        $this->assertFalse((bool) DB::table('bom_dars')->value('approved2'));
    }

    public function test_the_screens_carry_an_eco_through(): void
    {
        Livewire::test(EcoList::class)->set('request.doc_type', '2')->set('request.doc_no', 'DRG-1')->set('request.part_reference', 'PC-PLUG')->set('request.request_text', 'Change seat angle')
            ->call('raise')->assertRedirect(route('bom.ecos.show', 'ECO26A0001'));
        $form = Livewire::test(EcoForm::class, ['ecoNo' => 'ECO26A0001'])->assertSee('Request raised')->call('accept')->assertHasErrors('interchangeable')
            ->set('interchangeable', '1')->call('accept')->assertHasNoErrors()->assertSee('PC-PLUG')
            ->set('eco.change_category', '4')->set('eco.customer_approval', '1')->set('eco.impact_supplied', '0')->set('recall.PC-PLUG', true)->call('saveEco')->assertHasNoErrors()->assertSee('ECO is updated successfully')
            ->call('issue')->assertSee('For approval');
        $this->loginAs($this->approver);
        Livewire::test(EcoForm::class, ['ecoNo' => 'ECO26A0001'])->call('approve')->assertHasNoErrors()->assertSee('next issue');
        Livewire::test(EcoList::class)->set('status', 'approved')->assertSee('ECO26A0001');
        foreach (['bom.ecos.index', 'bom.dars'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('bom.ecos.show', 'ECO26A0001'))->assertOk()->assertSee('now at issue 3');
        $this->get(route('bom.ecos.show', 'NOPE'))->assertNotFound();
    }

    public function test_old_ecos_import_and_rerun_cleanly(): void
    {
        $dir = storage_path('framework/testing/eco');
        @mkdir($dir, 0777, true);
        file_put_contents("{$dir}/ECOdocRequestMaster.csv", "ECONumber,ECOType,DocType,PartReference,DocNo,IssueNo,ChangeDescription,Createdby,CreatedDt,Acceptedby,AcceptedDt,Rejectedby,RejectedDt,ReasonforRejections,EnsureInterchangeability\nECO24A0001,A,2,PC-PLUG,DRG-1,1,Old change,E1,2024-05-01 00:00:00,E2,2024-05-02 00:00:00,,,,True\n");
        file_put_contents("{$dir}/ECOdocMaster.csv", "ECONumber,ChangeCategory,ChangeDescription,ImpactonSuppliedParts,CustomerApproval,ImpactonToppart,OriginalInventoryValue,Additionalreworkcost,Scrapvalue,IssueForApproval,Createdby,CreatedDt,ReturnforCorrection,CorrectedBy,CorrectedDt,Approved,Approvedby,ApprovedDt,Verifiedby,Verifieddt,VerificationRemarks,VerifiedStatus,Shortclosedby,Shortcloseddt\nECO24A0001,1,Old change,False,False,True,,,,True,E1,2024-05-03 10:00:00,False,,,True,E3,2024-05-04 00:00:00,,,,False,,\n");
        file_put_contents("{$dir}/ECOdocPartMatPNdetailsMaster.csv", "ECONumber,PartcodeMatcodePN,Shippedrecall\nECO24A0001,PC-PLUG,True\n");
        file_put_contents("{$dir}/ECOChangeMgmtMaster.csv", "ECONumber,IssueForApproval,Createdby,Approved,Approvedby,ApprovedDt\n");
        file_put_contents("{$dir}/ECOdocPartnumdetailsMaster.csv", "ECONumber,Partnumber,UnderOrderQty,UnderOrderaction,UnderInspectionQty,UnderInspectionaction,InstockQty,Instockaction,WIPQty,WIPaction,FGQty,FGaction\n");
        file_put_contents("{$dir}/DAR.csv", "DARNumber,DARDate,PONumber,SubmitbyEmpCode,PartNum,TraceNum,DevQty,NCRNum,SGReference,DevSpc,Approved,ApprovebyEmpCode,ApproveDate,ApproveRemarks,Approved1,ApprovebyEmpCode1,ApproveDate1,ApproveRemarks1\nDAR2310001,2023-07-29 00:00:00,P2300089A,E5,PLUG-1,22L0041,1,,GRN2300161,OD off,True,E6,2023-07-29 00:00:00,OK,True,E7,2023-07-29 00:00:00,Proceed\n");
        foreach ([1, 2] as $run) {
            $this->artisan('bom:import-old-eco', ['folder' => $dir])->assertSuccessful();
        }
        $e = $this->ecos->find('ECO24A0001');
        $this->assertSame(['approved', 'E3', true], [EcoService::status($e), $e->approved_by_code, (bool) DB::table('bom_eco_codes')->where('eco_no', 'ECO24A0001')->value('shipped_recall')]);
        $this->assertSame(1, DB::table('bom_dars')->count());
        $this->assertSame([true, 'Proceed'], [(bool) DB::table('bom_dars')->value('approved2'), DB::table('bom_dars')->value('remarks2')]);
        array_map('unlink', glob("{$dir}/*.csv"));
    }

    public function test_sample_bom_data_seeds_and_clears(): void
    {
        $this->raiser->forceFill(['username' => 'admin'])->save();
        $this->seed(DemoBomSeeder::class);
        $this->seed(DemoBomSeeder::class);   // runs again cleanly
        $stages = DB::table('bom_assemblies')->where('wo_no', DemoBomSeeder::WO)->pluck('stage')->countBy()->all();
        $this->assertSame(['checking' => 1, 'draft' => 3, 'live' => 3, 'released' => 1], collect($stages)->sortKeys()->all());
        $this->assertSame(1, DB::table('bom_assemblies')->where('wo_no', DemoBomSeeder::WO)->whereNotNull('held_at')->count());
        $this->assertSame(1, DB::table('bom_assemblies')->where('wo_no', DemoBomSeeder::WO)->where('spare', true)->count());
        $this->assertSame('draft', EcoService::status(DB::table('bom_ecos')->where('doc_no', 'DEMO-DRG-001')->first()));

        $this->artisan('bom:demo-clear')->assertSuccessful();
        $this->assertSame(0, DB::table('bom_assemblies')->where('wo_no', DemoBomSeeder::WO)->count());
        $this->assertSame(0, DB::table('bom_part_numbers')->where('part_number', 'like', 'DEMO-%')->count());
        $this->assertSame(0, DB::table('bom_ecos')->count());
    }
}

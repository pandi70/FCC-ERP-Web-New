<?php

namespace Tests\Feature\Bom;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Bom\Livewire\MasterImport;
use Modules\Bom\Livewire\MasterList;
use Modules\Bom\Livewire\MasterView;
use Modules\Bom\Services\MasterImporter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** BOM masters loaded from old SQL Server exports, viewed and approved. */
class BomMastersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs($this->userWith(...array_keys(config('fcc_permissions.bom'))));
    }

    /** A CSV as SSMS "Save Results As" writes it. @param list<list<string>> $rows */
    private function csv(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bom').'.csv';
        $handle = fopen($path, 'w');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '');
        }
        fclose($handle);

        return $path;
    }

    /** @param list<list<mixed>> $rows */
    private function xlsx(array $rows): string
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'bom').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    private function partCodes(): string
    {
        return $this->csv([
            ['PIN', 'KeyNumber', 'RunningNumber', 'ActualPartCode', 'SuggestedPartCode', 'Description', 'PartType', 'Unit', 'IssueForApproval', 'ReturnforCorrection', 'Approved', 'CreatedDt', 'Createdby', 'BOrder1', 'Weight'],
            ['P012', 'K01', '00000001', 'R2600000001', 'NULL', 'Body, globe 4" #300', '1', 'Each', '1', '0', '1', '2019-05-21 10:15:00.000', 'EMP0017', '3', '12.5'],
            ['P012', 'K02', '00000002', 'R2600000002', 'NULL', 'Bonnet, globe 4" #300', '1', 'Each', '1', '1', '0', '2019-05-22 00:00:00.000', 'EMP0021', 'NULL', ''],
            ['P013', 'K03', '', 'NULL', 'S2600000003', 'Plug (awaiting a code)', '2', 'Each', '1', '0', '0', '21/05/2019', 'EMP0021', '', ''],
            ['P013', 'K04', '', 'NULL', 'NULL', 'No code at all', '2', 'Each', '0', '0', '0', '', '', '', ''],
        ]);
    }

    public function test_part_codes_import_with_approval_status_and_old_columns_kept(): void
    {
        $result = app(MasterImporter::class)->import('part-codes', $this->partCodes());

        $this->assertSame(['PartCodeMaster', 4, 3, 0, 1], [$result['source'], $result['rows'], $result['created'], $result['updated'], $result['skipped']]);
        $this->assertStringContainsString('Row 5: no ActualPartCode', $result['errors'][0]);

        $approved = DB::table('bom_part_codes')->where('part_code', 'R2600000001')->first();
        $this->assertSame('approved', $approved->approval_status);
        $this->assertSame('2019-05-21 10:15:00', $approved->legacy_created_at);
        $this->assertSame('EMP0017', $approved->created_by_code);
        $this->assertEquals(12.5, $approved->weight);
        $this->assertSame(['PartCodeMaster' => ['border1' => '3']], json_decode($approved->extra, true));
        $this->assertNull($approved->suggested_part_code); // "NULL" text is a null

        $this->assertSame('returned', DB::table('bom_part_codes')->where('part_code', 'R2600000002')->value('approval_status'));
        $awaiting = DB::table('bom_part_codes')->where('part_code', 'S2600000003')->first(); // suggested code used as the key
        $this->assertSame(['awaiting', '2019-05-21 00:00:00'], [$awaiting->approval_status, $awaiting->legacy_created_at]);

        // Loading the same export again updates instead of duplicating
        $again = app(MasterImporter::class)->import('part-codes', $this->partCodes());
        $this->assertSame([0, 3], [$again['created'], $again['updated']]);
        $this->assertSame(3, DB::table('bom_part_codes')->count());
    }

    public function test_part_number_is_one_record_from_both_old_tables(): void
    {
        $importer = app(MasterImporter::class);
        $importer->import('part-numbers', $this->csv([
            ['PartNum', 'PartCode', 'MatCode', 'BatchCode', 'PartType', 'IssueForApproval', 'Approved', 'PnUsedNBOM', 'BOMnumber'],
            ['PN-1001', 'R2600000001', 'M0400012', 'B01', '1', '1', '0', '1', 'BOM-77'],
        ]));
        $result = $importer->import('part-numbers', $this->xlsx([
            ['PartNum', 'Description', 'umMeasurement', 'Itemcost', 'Mat_Code', 'Cert_Code', 'TPI_Code', 'GLCode', 'HeatNoReq', 'Createddate', 'Location'],
            ['PN-1001', 'Body globe 4" #300 WCB', 'NOS', 18250.5, 'M0400012', 'C3', 'T1', '410020', 'True', 43831, 'Rack 4'],
        ]));

        $this->assertSame(['PartNumDetailMaster', 0, 1], [$result['source'], $result['created'], $result['updated']]);
        $pn = DB::table('bom_part_numbers')->where('part_number', 'PN-1001')->first();
        $this->assertSame(['R2600000001', 'M0400012', 'B01', 'BOM-77', 'NOS', 'C3', 'T1'], [$pn->part_code, $pn->mat_code, $pn->batch_code, $pn->bom_number, $pn->uom, $pn->cert_code, $pn->tpi_code]);
        $this->assertEquals(18250.5, $pn->item_cost);
        $this->assertSame([1, 1], [$pn->heat_no_req, $pn->used_in_bom]);
        $this->assertSame('awaiting', $pn->approval_status);            // the detail table has no approval flags: kept
        $this->assertSame('2020-01-01 00:00:00', $pn->legacy_created_at); // Excel date number
        $this->assertSame(['PartNumDetailMaster' => ['location' => 'Rack 4']], json_decode($pn->extra, true));
    }

    public function test_tree_import_replaces_the_rows_of_each_tree(): void
    {
        $importer = app(MasterImporter::class);
        $header = ['TreeNo', 'PartnumberTree', 'PartnumberSub', 'Orderby', 'Qty', 'LeadDays'];
        $importer->import('trees', $this->csv([$header, ['T1', 'PN-ASSY', 'PN-1', '1', '1', '10'], ['T1', 'PN-ASSY', 'PN-2', '2', '4', '5'],
            ['T1', 'PN-ASSY', 'PN-3', '3', '2', '5'], ['T2', 'PN-ASSY2', 'PN-9', '1', '1', '3']]));
        $result = $importer->import('trees', $this->csv([$header, ['T1', 'PN-ASSY', 'PN-1', '1', '1', '12'], ['T1', 'PN-ASSY', 'PN-4', '2', '8', '7']]));

        $this->assertSame(2, $result['created']);
        $this->assertSame(['PN-1', 'PN-4'], DB::table('bom_tree_items')->where('tree_no', 'T1')->orderBy('order_by')->pluck('child_part_number')->all());
        $this->assertSame(1, DB::table('bom_tree_items')->where('tree_no', 'T2')->count());
    }

    public function test_material_grade_codes_are_kept_per_material_flag(): void
    {
        $importer = app(MasterImporter::class);
        $result = $importer->import('reference', $this->csv([['SNo', 'MaterialGrade', 'Code', 'MaterialFlag'],
            ['1', 'A216 WCB/WCC', '01', 'M01'], ['2', '316', '01', 'M03']]), 'material_grade');
        $importer->import('material-codes', $this->csv([['Matcode', 'MatDescription', 'MaterialGrade', 'MaterialFlag', 'Approved'], ['M03001', 'Bar 316', '01', 'M03', '1']]));

        $this->assertSame(2, $result['created']);
        $id = DB::table('bom_material_codes')->where('mat_code', 'M03001')->value('id');
        Livewire::test(MasterView::class, ['master' => 'material-codes', 'recordId' => $id])->assertSee('(316)')->assertDontSee('A216 WCB');
    }

    public function test_file_from_another_table_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(MasterImporter::class)->import('material-codes', $this->csv([['PartNum', 'Description'], ['PN-1', 'x']]));
    }

    public function test_view_shows_reference_names_links_and_structure(): void
    {
        $importer = app(MasterImporter::class);
        $importer->import('reference', $this->csv([['PartTypeCode', 'PartType'], ['1', 'Machined'], ['2', 'Bought out']]), 'part_type');
        $importer->import('part-codes', $this->partCodes());
        $importer->import('part-numbers', $this->csv([['PartNum', 'PartCode', 'MatCode', 'Description', 'Approved'],
            ['PN-ASSY', 'R2600000001', 'M-UNKNOWN', 'Valve assembly', '1'], ['PN-1', 'R2600000001', '', 'Body', '1']]));
        $importer->import('trees', $this->csv([['TreeNo', 'PartnumberTree', 'PartnumberSub', 'Orderby', 'Qty'], ['T1', 'PN-ASSY', 'PN-1', '1', '1']]));

        $code = DB::table('bom_part_codes')->where('part_code', 'R2600000001')->value('id');
        Livewire::test(MasterView::class, ['master' => 'part-codes', 'recordId' => $code])
            ->assertSee('Machined')->assertSee('Part numbers using it (2)')->assertSee('border1');

        $assy = DB::table('bom_part_numbers')->where('part_number', 'PN-ASSY')->value('id');
        Livewire::test(MasterView::class, ['master' => 'part-numbers', 'recordId' => $assy])
            ->assertSee('Body, globe 4&quot; #300', false)->assertSee('not in the material code master yet')->assertSee('contains')->assertSee('PN-1');

        Livewire::test(MasterList::class, ['master' => 'trees'])->assertSee('T1')->assertSee('PN-ASSY');
        Livewire::test(MasterList::class, ['master' => 'part-codes'])->set('search', 'bonnet')
            ->assertSee('R2600000002')->assertDontSee('R2600000001');
    }

    public function test_awaiting_records_are_approved_or_returned_with_a_reason(): void
    {
        app(MasterImporter::class)->import('part-codes', $this->partCodes());
        $id = DB::table('bom_part_codes')->where('part_code', 'S2600000003')->value('id');

        Livewire::test(MasterView::class, ['master' => 'part-codes', 'recordId' => $id])
            ->call('returnForCorrection')->assertHasErrors('reason')
            ->set('reason', 'Wrong PIN')->call('returnForCorrection')->assertSee('Returned for correction')
            ->call('approve')->assertHasErrors('approval');
        $this->assertSame(['returned', 'Wrong PIN'], [DB::table('bom_part_codes')->find($id)->approval_status, DB::table('bom_part_codes')->find($id)->return_reason]);

        DB::table('bom_part_codes')->where('id', $id)->update(['approval_status' => 'awaiting']);
        Livewire::test(MasterView::class, ['master' => 'part-codes', 'recordId' => $id])->call('approve')->assertSee('Approved.');
        $this->assertSame('approved', DB::table('bom_part_codes')->find($id)->approval_status);

        $this->loginAs($this->userWith('bom.masters.view'));
        DB::table('bom_part_codes')->where('id', $id)->update(['approval_status' => 'awaiting']);
        Livewire::test(MasterView::class, ['master' => 'part-codes', 'recordId' => $id])->call('approve')->assertForbidden();
    }

    public function test_import_screen_and_artisan_command(): void
    {
        Livewire::test(MasterImport::class)
            ->set('master', 'material-codes')
            ->set('file', UploadedFile::fake()->createWithContent('MaterialCodeMaster.csv', file_get_contents($this->csv([
                ['Matcode', 'MatDescription', 'MaterialGroup', 'BaseSpec', 'NACE', 'Approved'], ['M0400012', 'ASTM A216 WCB', 'A1', 'ASTM A216', 'Yes', '1'],
            ]))))
            ->call('import')
            ->assertHasNoErrors()
            ->assertSee('MaterialCodeMaster')->assertSee('1 created');
        $this->assertSame('ASTM A216 WCB', DB::table('bom_material_codes')->where('mat_code', 'M0400012')->value('description'));

        $this->artisan('bom:import', ['master' => 'reference', 'file' => $this->csv([['BrishCode', 'MaterialGroup', 'SP'], ['A1', 'Carbon steel', 'Y']]), '--list' => 'material_group'])
            ->expectsOutputToContain('MaterialGroupMaster: 1 row(s), 1 created')
            ->assertSuccessful();
        $this->assertSame('Carbon steel', DB::table('bom_reference_values')->where(['list' => 'material_group', 'code' => 'A1'])->value('name'));
    }
}

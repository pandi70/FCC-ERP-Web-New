<?php

namespace Tests\Feature\Bom;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Bom\Livewire\CostBook;
use Modules\Bom\Livewire\StandardTables;
use Modules\Bom\Livewire\TrimDesignations;
use Modules\Bom\Services\CostBookService;
use Modules\Bom\Services\StandardTableService;
use Modules\Bom\Services\TrimDesignationService;
use Tests\TestCase;

class StandardTablesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private StandardTableService $tables;

    protected function setUp(): void
    {
        parent::setUp();
        $now = now();
        foreach (['1021279', '1023052', '1036001/02'] as $code) {
            DB::table('bom_part_codes')->insert(['part_code' => $code, 'description' => "Part {$code}", 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('bom_material_codes')->insert(['mat_code' => 'M04004', 'description' => 'SS316 bar', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now]);
        // TrimMatlDesignationSuffix as in the old system
        foreach ([[193, '', 0, 0, 0, null], [194, 'N', 1, 0, 0, null], [195, 'S', 0, 1, 0, null], [196, 'NS', 1, 1, 0, null], [201, 'NF', 1, 0, 1, null], [202, 'NF', 0, 0, 1, null], [203, 'NL', 1, 0, 0, 1], [204, '', 0, 0, 0, 0]] as [$id, $suffix, $nace, $soft, $fire, $lam]) {
            DB::table('bom_trim_suffixes')->insert(['id' => $id, 'suffix' => $suffix, 'nace' => $nace, 'soft_seat' => $soft, 'firesafe' => $fire, 'laminated' => $lam]);
        }
        $this->user = $this->userWith('bom.std.view', 'bom.std.edit', 'bom.cost.view', 'bom.cost.edit');
        $this->user->forceFill(['empcode' => 'E-STD'])->save();
        $this->loginAs($this->user);
        $this->tables = app(StandardTableService::class);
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

    /** A Series 10 body row (A001). */
    private function body(array $changes = []): array
    {
        return array_replace_recursive(['category' => '0', 'part_status' => '1', 'temp_flag' => false, 'remarks' => '',
            'params' => ['valve_size' => '2', 'rating' => 'ASME 300', 'body_style' => 'Globe', 'matl_form' => 'Cast', 'end_con' => 'Flanged', 'end_fin' => 'RF'],
            'parts' => ['partcode' => ['code' => '1021279', 'qty' => '1'], 'partcoder' => ['code' => '1023052', 'qty' => '1']]], $changes);
    }

    public function test_every_old_standard_table_is_defined(): void
    {
        $defs = $this->tables->definitions();
        $this->assertCount(47, $defs);
        $this->assertSame(['valve_size', 'rating', 'body_style', 'matl_form', 'end_con', 'end_fin'], array_keys($defs['A001']['params']));
        $this->assertSame(['Part code', 'qty'], $defs['A001']['parts']['partcode']);
        $this->assertSame('qty', $defs['A004']['parts']['partcode'][1]);
        $this->assertArrayHasKey('stemrm', $defs['A003']['parts']);
        $this->assertSame('Series 20/21', $defs['A028']['group']);
    }

    public function test_a_row_is_numbered_and_its_parameters_must_not_repeat(): void
    {
        $this->assertSame(1, $this->tables->save('A001', null, $this->body(), $this->user));
        $this->assertSame(2, $this->tables->save('A001', null, $this->body(['params' => ['valve_size' => '3']]), $this->user));
        $this->refused('row.params', fn () => $this->tables->save('A001', null, $this->body(['params' => ['body_style' => ' globe ']]), $this->user));  // same parameters, any case
        $this->assertSame(3, $this->tables->save('A001', null, $this->body(['category' => '1', 'remarks' => 'Customer special']), $this->user));         // a special may share them
        $this->refused('row.remarks', fn () => $this->tables->save('A001', null, $this->body(['params' => ['valve_size' => '4'], 'category' => '1']), $this->user));
        $this->refused('row.params', fn () => $this->tables->save('A001', null, $this->body(['params' => array_fill_keys(['valve_size', 'rating', 'body_style', 'matl_form', 'end_con', 'end_fin'], '')]), $this->user));
        $this->refused('row', fn () => $this->tables->save('A001', 999, $this->body(), $this->user));
        $this->refused('table', fn () => $this->tables->save('Z999', null, $this->body(), $this->user));

        $row = DB::table('bom_std_rows')->where('std_no', 1)->first();
        $this->assertSame(['2', 'ASME 300'], [json_decode($row->params, true)['valve_size'], json_decode($row->params, true)['rating']]);
        $this->assertSame(['code' => '1021279', 'qty' => 1], json_decode($row->parts, true)['partcode']);
        $this->assertSame('E-STD', $row->created_by_code);
    }

    public function test_part_codes_must_be_known_and_quantities_given(): void
    {
        $this->refused('row.parts', fn () => $this->tables->save('A001', null, $this->body(['parts' => ['partcode' => ['code' => ''], 'partcoder' => ['code' => '']]]), $this->user));
        $this->refused('row.parts.partcode.qty', fn () => $this->tables->save('A001', null, $this->body(['parts' => ['partcode' => ['qty' => '0']]]), $this->user));
        $this->refused('row.parts.partcoder.code', fn () => $this->tables->save('A001', null, $this->body(['parts' => ['partcoder' => ['code' => 'NOPE-1']]]), $this->user));
        $this->assertSame(1, $this->tables->save('A001', null, $this->body(['temp_flag' => true, 'parts' => ['partcoder' => ['code' => 'NOPE-1']]]), $this->user));  // a temporary row may
        $this->assertSame(['NOPE-1' => true], $this->tables->unknownCodes(['1021279', 'NOPE-1', 'M04004', '']));

        // A row brought over with an unknown code can still be changed while that code stays as it was
        DB::table('bom_std_rows')->where('std_no', 1)->update(['temp_flag' => false]);
        $id = (int) DB::table('bom_std_rows')->value('id');
        $this->tables->save('A001', $id, $this->body(['parts' => ['partcoder' => ['code' => 'NOPE-1']], 'remarks' => 'Checked']), $this->user);
        $this->assertSame('Checked', DB::table('bom_std_rows')->value('remarks'));
        $this->refused('row.parts.partcoder.code', fn () => $this->tables->save('A001', $id, $this->body(['parts' => ['partcoder' => ['code' => 'NOPE-2']]]), $this->user));
    }

    public function test_a_retired_row_frees_its_parameters_and_lookup_finds_the_active_one(): void
    {
        $this->tables->save('A001', null, $this->body(), $this->user);
        $id = (int) DB::table('bom_std_rows')->value('id');
        $this->tables->save('A001', $id, $this->body(['part_status' => '3']), $this->user);
        $this->assertSame(2, $this->tables->save('A001', null, $this->body(['parts' => ['partcode' => ['code' => '1036001/02']]]), $this->user));
        $this->refused('row.params', fn () => $this->tables->save('A001', $id, $this->body(), $this->user));   // cannot bring the old one back beside it

        $found = $this->tables->lookup('A001', ['valve_size' => '2', 'rating' => 'ASME 300']);
        $this->assertSame([2], $found->pluck('std_no')->all());
        $this->assertSame('1036001/02', $found->first()->parts['partcode']['code']);
        $this->assertSame(['ASME 300'], $this->tables->values('A001')['rating']);
    }

    public function test_trim_designation_suffix_follows_the_old_rule(): void
    {
        $trims = app(TrimDesignationService::class);
        $this->assertSame('NM', $trims->suffix('21', true, false, false, false, false));
        $this->assertSame('NL', $trims->suffix('21', true, false, false, true, false));
        $this->assertSame('NF', $trims->suffix('20', true, false, true, false, false));
        $this->assertSame('NS', $trims->suffix('20', true, true, false, false, false));
        $this->assertSame('NS', $trims->suffix('20', false, true, false, false, false));   // soft seat only: N in front
        $this->assertSame('NM', $trims->suffix('20', true, false, false, false, false));
        $this->assertSame('NX', $trims->suffix('10', true, false, false, false, true));
        $this->assertSame('TD2007NF', $trims->designation('20', '07', 'NF'));
        $this->assertSame('TD3012NL', $trims->designation('21', '12', 'NL'));
    }

    public function test_a_trim_designation_is_made_once(): void
    {
        $trims = app(TrimDesignationService::class);
        $data = ['std_spl' => '0', 'part_status' => '1', 'product_series' => '20', 'construction' => '20', 'plug_moc' => '61', 'logic_no' => '01', 'nace' => true, 'firesafe' => true,
            'components' => ['disc_assembly' => 'M05022', 'drive_shaft' => 'M04004'], 'materials' => ['shaft' => '03']];
        $this->assertSame('01', $trims->nextLogicNo('20'));
        $this->assertSame('TD2001NF', $trims->save(null, $data, $this->user));
        $this->assertSame('02', $trims->nextLogicNo('20'));
        $this->refused('trim.logic_no', fn () => $trims->save(null, $data, $this->user));
        $this->refused('trim.spl_remarks', fn () => $trims->save(null, ['std_spl' => '1', 'logic_no' => '02'] + $data, $this->user));
        $this->assertSame('TD2002NFX', $trims->save(null, ['std_spl' => '1', 'logic_no' => '02', 'spl_remarks' => 'Hard faced'] + $data, $this->user));
        $this->refused('trim.ga_num', fn () => $trims->save(null, ['product_series' => '10', 'construction' => 'A'] + $data, $this->user));        // globe trims need the GA number
        $this->refused('trim.components', fn () => $trims->save(null, ['logic_no' => '03', 'components' => []] + $data, $this->user));
        $this->refused('trim.logic_no', fn () => $trims->save(null, ['logic_no' => '3A'] + $data, $this->user));

        $row = DB::table('bom_trim_designations')->where('designation', 'TD2001NF')->first();
        $this->assertSame(['disc_assembly' => 'M05022', 'drive_shaft' => 'M04004'], json_decode($row->components, true));
        $this->assertFalse((bool) $row->laminated);

        // An old designation keeps its text when changed, unless what makes it up changes
        DB::table('bom_trim_designations')->insert(['designation' => 'T10221N', 'product_series' => '10', 'construction' => 'A', 'plug_moc' => '01', 'logic_no' => '102', 'suffix' => 'N', 'nace' => true, 'ga_num' => 'GA101']);
        $old = (int) DB::table('bom_trim_designations')->where('designation', 'T10221N')->value('id');
        $globe = ['product_series' => '10', 'construction' => 'A', 'plug_moc' => '01', 'logic_no' => '102', 'nace' => true, 'ga_num' => 'GA101', 'components' => ['plug_assembly' => 'M05112']];
        $this->assertSame('T10221N', $trims->save($old, $globe, $this->user));
        $this->assertSame('TD10102NS', $trims->save($old, ['soft_seat' => true] + $globe, $this->user));
    }

    public function test_the_cost_book(): void
    {
        $book = app(CostBookService::class);
        $key = ['valve_size' => '2', 'rating' => 'ASME 150', 'seat_bore' => '1.625', 'trim_type' => 'Contoured', 'balancing' => 'Unbalanced', 'body_style' => ''];
        $id = $book->save(null, $key + ['cost_wcb' => '25166.71'], $this->user);
        $this->refused('cost.valve_size', fn () => $book->save(null, $key + ['cost_cf8m' => '1'], $this->user));
        $this->refused('cost.cost_wcb', fn () => $book->save(null, ['rating' => 'ASME 300'] + $key, $this->user));
        $this->refused('cost.cost_lcb', fn () => $book->save(null, ['rating' => 'ASME 300', 'cost_lcb' => '-1'] + $key, $this->user));
        $this->refused('cost.rating', fn () => $book->save(null, ['rating' => ''] + $key + ['cost_wcb' => '1'], $this->user));
        $book->save($id, $key + ['cost_wcb' => '26000', 'cost_cf8m' => '41000'], $this->user);
        $this->assertSame([26000.0, 41000.0, null], [(float) DB::table('bom_std_costs')->value('cost_wcb'), (float) DB::table('bom_std_costs')->value('cost_cf8m'), DB::table('bom_std_costs')->value('cost_lcb')]);
        $book->delete($id);
        $this->assertSame(0, DB::table('bom_std_costs')->count());
    }

    public function test_the_screens(): void
    {
        Livewire::test(StandardTables::class)->assertSee('A001 - Body M/C')->call('create')
            ->set('row.params.valve_size', '2')->set('row.params.rating', 'ASME 300')->set('row.parts.partcode.code', '1021279')->set('row.parts.partcode.qty', '1')
            ->call('save')->assertHasNoErrors()->assertSee('Added Std no 1 in A001')
            ->call('create')->set('row.params.valve_size', '2')->set('row.params.rating', 'ASME 300')->set('row.parts.partcode.code', 'NOPE')->set('row.parts.partcode.qty', '1')
            ->call('save')->assertHasErrors('row.parts.partcode.code')
            ->call('cancel')->set('filter.rating', 'ASME 300')->assertSee('1021279')->set('table', 'A003')->assertSee('Plug+Stem')->assertSet('filter', []);
        $id = (int) DB::table('bom_std_rows')->value('id');
        Livewire::test(StandardTables::class)->call('edit', $id)->assertSet('row.parts.partcode.qty', '1')->set('row.part_status', '2')->call('save')->assertHasNoErrors()
            ->set('status', '2')->assertSee('1021279')->set('status', '1')->assertDontSee('1021279');

        Livewire::test(TrimDesignations::class)->call('create')->set('trim.product_series', '21')->assertSet('trim.logic_no', '01')->set('trim.construction', '30')->set('trim.plug_moc', '62')
            ->set('trim.laminated', true)->assertSee('TD3001NL')->set('trim.components.disc_assembly', 'M05022')->call('save')->assertHasNoErrors()->assertSee('TD3001NL saved');

        Livewire::test(CostBook::class)->call('create')->set('cost.valve_size', '1')->set('cost.rating', 'ASME 150')->set('cost.cost_wcb', '14661.2')->call('save')->assertHasNoErrors()->assertSee('14,661.20');

        foreach (['bom.std.tables', 'bom.std.trims', 'bom.std.costs'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('bom.std.tables', ['table' => 'A030']))->assertOk()->assertSee('Disc shaft assembly (DOBV)');
        $this->loginAs($this->userWith('bom.std.view'));
        $this->get(route('bom.std.costs'))->assertForbidden();
        Livewire::test(StandardTables::class)->call('create')->assertForbidden();
    }

    public function test_old_standard_data_imports_and_reruns_cleanly(): void
    {
        $dir = storage_path('framework/testing/std');
        @mkdir($dir, 0777, true);
        file_put_contents("{$dir}/A001.csv", "\"PIN\",\"ValveSize\",\"Rating\",\"BodyStyle\",\"MatlForm\",\"EndCon\",\"EndFin\",\"PartCode\",\"Qty\",\"PartCodeR\",\"QtyR\",\"PartStatus\",\"PartCategory\",\"CreatedBy\",\"CreatedDt\",\"StdNo\",\"Remarks\",\"TempFlag\"\n\"A001\",\"1\",\"ASME 150\",\"Globe\",\"Cast\",\"Flanged\",\"RF\",\"1021279\",\"1\",\"1023052\",\"1\",\"1\",\"0\",\"EMP0017\",\"2024-03-01 00:00:00\",\"7\",\"\",\"False\"\n");
        file_put_contents("{$dir}/A015.csv", "\"PIN\",\"Series\",\"PartNumber\",\"Qty\",\"PartStatus\",\"PartCategory\",\"CreatedBy\",\"CreatedDt\",\"StdNo\",\"Remarks\",\"TempFlag\"\n\"A015\",\"10\",\"1166001-M10002\",\"1\",\"1\",\"0\",\"E1\",\"2024-03-01 00:00:00\",\"1\",\"\",\"False\"\n");
        file_put_contents("{$dir}/A015_sg.csv", "\"PIN\",\"BodyStyle\",\"MatCode\",\"PartCode\",\"PartNumber\",\"Qty\",\"PartStatus\",\"PartCategory\",\"CreatedBy\",\"CreatedDt\",\"StdNo\",\"Remarks\",\"TempFlag\"\n\"A015\",\"Globe Straight\",\"M10002\",\"1166001\",\"1166001-M10002\",\"1\",\"1\",\"0\",\"E1\",\"\",\"1\",\"\",\"\"\n");
        file_put_contents("{$dir}/trim_suffix.csv", "\"Sno\",\"Suffix\",\"NACE\",\"SoftSeat\",\"Firesafe\",\"Laminated\"\n\"194\",\"N\",\"True\",\"False\",\"False\",\"\"\n");
        file_put_contents("{$dir}/trim.csv", "\"Sno\",\"StdSpl\",\"ProductSeries\",\"Construction\",\"TrimType\",\"PlugMOC\",\"LogicNo\",\"Suffix\",\"PlugStemCon\",\"NACE\",\"SoftSeatchk\",\"Firesafe\",\"Laminated\",\"MatlFormCombination\",\"FillerMatl\",\"StemMatl\",\"CageMatl\",\"SeatMatl\",\"ShaftMatl\",\"SplProcessTrim\",\"Remarks\",\"TrimDesignation\",\"Plug Assembly\",\"Seat\",\"DiscAssembly\",\"EntrybyCode\",\"DateofEntry\",\"SplRemarks\",\"PartStatus\",\"GANum\"\n\"138\",\"0\",\"10\",\"A\",\"\",\"01\",\"102\",\"N\",\"\",\"True\",\"\",\"\",\"\",\"BBC\",\"\",\"03\",\"\",\"\",\"\",\"\",\"\",\"T10221N\",\"M05112\",\"M04004\",\"\",\"CON0002\",\"2026-01-31 00:00:00\",\"NA\",\"1\",\"GA101\"\n");
        file_put_contents("{$dir}/cost.csv", "\"Valvesize\",\"Class\",\"SeatBore\",\"TrimType\",\"Balancing\",\"BodyStyle\",\"WCB\",\"CF8M\",\"LCB\",\"4A\",\"6A\",\"CreatedDt\",\"Createdby\",\"LastModifiedBy\",\"LastModifiedDt\"\n\"1\",\"ASME 150\",\"0.875\",\"Contoured\",\"Unbalanced\",\"\",\"14661.2\",\"\",\"\",\"\",\"\",\"2023-02-01 00:00:00\",\"EMP0017\",\"\",\"\"\n");
        foreach ([1, 2] as $run) {
            $this->artisan('bom:import-old-standards', ['folder' => $dir])->expectsOutputToContain('3 standard table rows, 1 trim designations, 1 cost book rows')->assertSuccessful();
        }
        $this->assertSame(3, DB::table('bom_std_rows')->count());
        $body = DB::table('bom_std_rows')->where('table_code', 'A001')->first();
        $this->assertSame([7, 'EMP0017', '1 | asme 150'], [(int) $body->std_no, $body->created_by_code, str_replace('|', ' | ', substr($body->signature, 0, 10))]);
        $this->assertSame(['code' => '1023052', 'qty' => 1], json_decode($body->parts, true)['partcoder']);
        $this->assertSame([1, 100001], DB::table('bom_std_rows')->where('table_code', 'A015')->orderBy('std_no')->pluck('std_no')->map(fn ($n) => (int) $n)->all());
        $this->assertSame('M10002', json_decode(DB::table('bom_std_rows')->where('std_no', 100001)->value('params'), true)['mat_code']);
        $trim = DB::table('bom_trim_designations')->first();
        $this->assertSame(['T10221N', ['plug_assembly' => 'M05112', 'seat' => 'M04004'], ['stem' => '03'], null, '2026-01-31'],
            [$trim->designation, json_decode($trim->components, true), json_decode($trim->materials, true), $trim->spl_remarks, substr((string) $trim->entered_on, 0, 10)]);
        $this->assertSame(14661.2, (float) DB::table('bom_std_costs')->value('cost_wcb'));
        array_map('unlink', glob("{$dir}/*.csv"));
    }
}

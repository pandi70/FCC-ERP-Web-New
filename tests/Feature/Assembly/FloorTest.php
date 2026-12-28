<?php

namespace Tests\Feature\Assembly;

use App\Models\User;
use App\Support\UnitContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Assembly\Livewire\RunningCard;
use Modules\Assembly\Livewire\WipDetails;
use Modules\Assembly\Services\AanService;
use Modules\Assembly\Services\FloorService;
use Tests\TestCase;

/** Plan step 2a: running card, WIP details, and the assembly completed date the AIR delay rule reads. */
class FloorTest extends TestCase
{
    use RefreshDatabase;

    private const WO = '260060DE';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->user = $this->userWith(...array_keys(config('fcc_permissions.assembly')));
        $this->user->forceFill(['empcode' => 'E0001'])->save();
        $this->loginAs($this->user);
        app(UnitContext::class)->set(1);
        DB::table('customers')->insert(['id' => 1, 'code' => '0001', 'company_name' => 'Alpha Refineries', 'created_at' => now(), 'updated_at' => now()]);
        $wo = DB::table('work_orders')->insertGetId(['unit' => 1, 'wo_no' => self::WO, 'wo_type_id' => 1, 'wo_date' => '2026-11-01', 'issue_date' => '2026-11-01', 'customer_id' => 1,
            'loi_no' => 'L', 'customer_po_no' => 'P', 'customer_po_date' => '2026-11-01', 'po_receipt_date' => '2026-11-01', 'currency_id' => 1, 'exchange_factor' => 1,
            'valve_qty' => 2, 'spare_qty' => 1, 'total_value' => 1, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['V-1', 'valve'], ['V-2', 'valve'], ['SP-1', 'spare']] as $i => [$serial, $kind]) {
            DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => self::WO, 'serial_no' => $serial, 'tag_no' => "FV-{$i}", 'spare' => $kind === 'spare', 'qty' => 1, 'issued_qty' => 1, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('work_order_lines')->insert(['work_order_id' => $wo, 'item_no' => $i + 1, 'serial_no' => $serial, 'kind' => $kind, 'description' => 'Globe valve', 'quantity' => 1, 'unit_price' => 1000,
                'spec' => $kind === 'valve' ? json_encode(['CV' => '12', 'Actuator Model' => 'PA-40']) : null, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('lookup_values')->insert([['list' => 'valve_primer', 'legacy_id' => 1, 'name' => 'Zinc primer', 'sort_order' => 1, 'is_active' => true],
            ['list' => 'aan_delay_reason', 'legacy_id' => 1, 'name' => 'Waiting for TPI', 'sort_order' => 1, 'is_active' => true]]);
    }

    private function floor(): FloorService
    {
        return app(FloorService::class);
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

    private function card(string $serial, array $signoffs): object
    {
        $data = $this->floor()->cardData(null);
        foreach ($signoffs as $k => [$by, $on]) {
            $data[array_key_exists($k, config('fcc_assembly_card.fat.s')) ? 'fat' : 'functional']['s'][$k] = ['by' => $by, 'on' => $on];
        }

        return $this->floor()->saveCard(1, $serial, $data, $this->user);
    }

    public function test_running_card_is_numbered_once_per_valve_serial_and_keeps_every_tab(): void
    {
        $this->assertSame(['V-1', 'V-2'], $this->floor()->cardSerials(1, self::WO, false)->pluck('serial_no')->all(), 'valves only');
        $data = $this->floor()->cardData(null);
        $data['fat']['g']['tests']['shell']['pressure'] = '30 bar';
        $data['material']['g']['parts']['body']['heat'] = 'H-778';
        $data['valve_paint']['f']['dust_level'] = '2';
        $card = $this->floor()->saveCard(1, 'V-1', $data, $this->user);
        $this->assertSame('2600001', $card->card_no);
        $this->assertSame('2600002', $this->card('V-2', [])->card_no);

        $again = $this->floor()->saveCard(1, 'V-1', $this->floor()->cardData($card), $this->user);
        $this->assertSame('2600001', $again->card_no, 'saving again keeps the number');
        $back = $this->floor()->cardData($again);
        $this->assertSame('30 bar', $back['fat']['g']['tests']['shell']['pressure']);
        $this->assertSame('H-778', $back['material']['g']['parts']['body']['heat']);
        $this->assertSame('2', $back['valve_paint']['f']['dust_level']);
        $this->assertSame([], $this->floor()->cardSerials(1, self::WO, false)->all());
        $this->assertSame('12', $this->floor()->valveDetails('V-1')['CV']);

        $this->refused('serial', fn () => $this->card('SP-1', []));
        $this->refused('functional.s.painted.by', fn () => $this->card('V-1', ['painted' => ['NOBODY', '2026-12-01']]));
        $this->refused('functional.s.valve_calibration.on', fn () => $this->card('V-1', ['valve_calibration' => ['E0001', '2026-12-25']]));
    }

    public function test_wip_details_new_then_modify(): void
    {
        $this->assertSame(['V-1', 'V-2'], $this->floor()->wipSerials(1, self::WO, 'new')->pluck('serial_no')->all());
        $this->floor()->saveWip(1, 'V-1', ['receipt' => true, 'receipt_on' => '2026-12-01', 'technician_by' => 'E0001', 'technician_on' => '2026-12-01',
            'act_paint_na' => true, 'act_paint_by' => 'E0001', 'valve_paint_by' => 'E0001', 'valve_paint_on' => '2026-12-05', 'valve_primer_id' => 1, 'valve_primer_on' => '2026-12-02'], $this->user, true);
        $w = DB::table('asm_wip_details')->where('serial_no', 'V-1')->first();
        $this->assertNull($w->act_paint_by, 'not applicable clears the painter');
        $this->assertSame('2026-12-05', $w->valve_paint_on);
        $this->assertSame(['V-2'], $this->floor()->wipSerials(1, self::WO, 'new')->pluck('serial_no')->all());

        $this->refused('serial', fn () => $this->floor()->saveWip(1, 'V-1', [], $this->user, true));
        $this->refused('serial', fn () => $this->floor()->saveWip(1, 'V-2', [], $this->user, false));
        $this->refused('valve_primer_id', fn () => $this->floor()->saveWip(1, 'V-1', ['valve_primer_id' => 9], $this->user, false));
        $this->floor()->saveWip(1, 'V-1', ['remarks' => 'Waiting for paint'], $this->user, false);
        $this->assertSame('Waiting for paint', DB::table('asm_wip_details')->where('serial_no', 'V-1')->value('remarks'));
        DB::table('mrp_serials')->where('serial_no', 'V-1')->update(['despatch_qty' => 1]);
        $this->assertSame([], $this->floor()->wipSerials(1, self::WO, 'modify')->all(), 'despatched serials are not changed');
        $this->assertSame(['V-1'], $this->floor()->wipSerials(1, self::WO, 'view')->pluck('serial_no')->all());
    }

    public function test_assembly_completed_date_is_the_later_of_calibration_and_valve_painting(): void
    {
        $this->assertNull($this->floor()->completedOn('V-1'));
        $this->card('V-1', ['valve_calibration' => ['E0001', '2026-12-03']]);
        $this->assertNull($this->floor()->completedOn('V-1'), 'no WIP details yet');
        $this->floor()->saveWip(1, 'V-1', ['valve_paint_by' => 'E0001', 'valve_paint_on' => '2026-12-05'], $this->user, true);
        $this->assertSame('2026-12-05', $this->floor()->completedOn('V-1')->toDateString());
        $this->floor()->saveWip(1, 'V-1', ['valve_paint_na' => true], $this->user, false);
        $this->assertSame('2026-12-03', $this->floor()->completedOn('V-1')->toDateString(), 'painting not applicable: calibration date');
        $this->floor()->saveWip(1, 'V-1', [], $this->user, false);
        $this->assertNull($this->floor()->completedOn('V-1'), 'valve painting still to do');
    }

    public function test_air_needs_a_delay_reason_ten_days_after_assembly_was_completed(): void
    {
        DB::table('str_settings')->insert(['unit' => 1, 'open_month' => '2026-12-01']);
        DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => 'ISS2600009', 'order_no' => self::WO, 'serial_no' => 'V-1', 'iss_date' => '2026-12-01', 'iss_type' => 0, 'system_generated' => true,
            'ord_qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('str_issue_order_lines')->insert(['iss_no' => 'ISS2600009', 'sno' => 1, 'part_number' => 'P-1', 'qty_required' => 1, 'qty_issued' => 1]);
        $this->card('V-1', ['valve_calibration' => ['E0001', '2026-12-03']]);
        $this->floor()->saveWip(1, 'V-1', ['valve_paint_na' => true], $this->user, true);
        $aans = app(AanService::class);

        $this->refused('delay_reason_id', fn () => $aans->raiseAir(1, 'ISS2600009', ['qty' => 1, 'aan_date' => '2026-12-13'], $this->user));
        $aan = $aans->raiseAir(1, 'ISS2600009', ['qty' => 1, 'aan_date' => '2026-12-12'], $this->user);
        $aans->updateAir($aan->aan_no, ['qty' => 1], $this->user); // 9 days after the 3rd: no reason needed
        DB::table('asm_aans')->where('id', $aan->id)->update(['aan_date' => '2026-12-13']);
        $this->refused('delay_reason_id', fn () => $aans->updateAir($aan->aan_no, ['qty' => 1], $this->user));
        $aans->updateAir($aan->aan_no, ['qty' => 1, 'delay_reason_id' => 1], $this->user);
        $this->assertSame(1, (int) DB::table('asm_aans')->where('id', $aan->id)->value('delay_reason_id'));
    }

    public function test_screens_render_save_and_refuse_view_only_users(): void
    {
        Livewire::test(RunningCard::class)->call('openWo', self::WO)->assertSee('V-1')->call('pick', 'V-1')->assertSee('PA-40')
            ->set('data.fat.g.tests.seat.result', 'OK')->call('save')->assertHasNoErrors()->assertSee('2600001');
        Livewire::test(RunningCard::class)->assertSee('2600001')->call('openWo', 'NOPE')->assertHasErrors('wo');
        Livewire::test(WipDetails::class)->call('openWo', self::WO)->call('pick', 'V-2')->set('form.receipt', true)->call('save')->assertHasNoErrors();
        $this->assertTrue((bool) DB::table('asm_wip_details')->where('serial_no', 'V-2')->value('receipt'));
        Livewire::test(WipDetails::class)->set('mode', 'view')->call('openWo', self::WO)->call('pick', 'V-2')->call('save')->assertForbidden();

        $this->get(route('assembly.running-card'))->assertOk();
        $this->get(route('assembly.wip'))->assertOk();
        $this->loginAs($this->userWith('assembly.view'));
        Livewire::test(RunningCard::class)->call('openWo', self::WO)->call('pick', 'V-2')->call('save')->assertForbidden();
        Livewire::test(WipDetails::class)->call('openWo', self::WO)->call('pick', 'V-1')->call('save')->assertForbidden();
    }

    public function test_new_card_button_lists_orders_with_serials_still_without_a_card(): void
    {
        $this->card('V-1', []);
        Livewire::test(RunningCard::class)->assertSee('New card')->call('newCard')->assertSee(self::WO)->assertSee('Alpha Refineries')
            ->set('search', 'nothing-like-this')->assertDontSee(self::WO)->set('search', '')
            ->call('openWo', self::WO)->assertSee('V-2')->assertSee('Create card')->assertSee('Cards already made')->assertDontSee('SP-1')
            ->call('pick', 'V-2')->call('save')->assertHasNoErrors();
        $this->assertSame([], $this->floor()->pendingWorkOrders(1)->all());

        // sign-offs take the employee master as well as logins; resigned employees are kept but not offered
        DB::table('employees')->insert([['empcode' => 'EMP0017', 'name' => 'Ravi', 'resigned' => false], ['empcode' => 'EMP0099', 'name' => 'Old hand', 'resigned' => true]]);
        $this->assertSame(['E0001', 'EMP0017'], $this->floor()->employees()->keys()->sort()->values()->all());
        $card = $this->card('V-2', ['kit_released' => ['EMP0017', '2026-12-19'], 'painted' => ['EMP0099', '2026-12-19']]);
        $this->assertSame('EMP0099', json_decode($card->data, true)['functional']['s']['painted']['by']);
        $this->refused('functional.s.accessories.by', fn () => $this->card('V-2', ['accessories' => ['NOBODY', '2026-12-19']]));

        $this->loginAs($this->userWith('assembly.view'));
        Livewire::test(RunningCard::class)->assertDontSee('New card')->call('newCard')->assertForbidden();
    }

    public function test_old_running_cards_are_imported_and_web_cards_are_kept(): void
    {
        $dir = sys_get_temp_dir().'/arc-'.uniqid();
        mkdir($dir);
        $csv = fn (string $name, array $rows) => file_put_contents("{$dir}/{$name}.csv", implode("\n", array_map(fn ($r) => '"'.implode('","', $r).'"', $rows))."\n");
        $csv('ARC_AssemblyRunningCardMaster', [['AssemblyRunningCardNo', 'AssemblyRunningCardDate', 'SerialNo', 'CreatedBy', 'ModifyBy', 'ACTSerialNo', 'PositionerSerialNo'],
            ['2300034', '03/27/2024 00:00:00', 'V-1', 'EMP0017', '', 'ACT-9', 'POS-9'], ['2300035', '03/28/2024 00:00:00', 'V-2', 'EMP0017', '', '', ''], ['2300036', '03/28/2024 00:00:00', 'NOT-IN-MRP', '', '', '', '']]);
        $csv('ARC_MaterialTraceabilityDetails', [['AssemblyRunningCardNo', 'Convaltype', 'BodyPartNumber', 'BodyHeatNo', 'BodyFCCUniqueNo', 'BodyNDTNo', 'PartNumber8', 'HeatNo8', 'FCCUniqueNo8', 'NDTNo8'],
            ['2300034', 'B', 'BODY-1', 'H1', 'U1', 'N1', 'P8', 'H8', 'U8', 'N8']]);
        $csv('ARC_FunctionalTests', [['AssemblyRunningCardNo', 'KitReleasedby', 'KitReleasedDate', 'ShellTestby', 'ShellTestDate', 'ValveCalibrationby', 'ValveCalibrationDate', 'OpenReq', 'OpenActual', 'OpenTestResults'],
            ['2300034', 'EMP0017', '01/19/2024 00:00:00', 'EMP0005', '01/20/2024 00:00:00', '0', '01/19/2024 00:00:00', '10 s', '6 s', 'OK']]);
        $this->card('V-2', []); // made in the web ERP

        $this->artisan('assembly:import-old', ['folder' => $dir])->expectsOutputToContain('Running cards: 1')->assertSuccessful();
        $this->artisan('assembly:import-old', ['folder' => $dir])->assertSuccessful(); // again: same card updated
        $card = DB::table('asm_running_cards')->where('serial_no', 'V-1')->first();
        $data = json_decode($card->data, true);
        $this->assertSame(['2300034', '2024-03-27', 'ACT-9'], [$card->card_no, $card->card_date, $data['valve']['f']['act_serial']]);
        $this->assertSame(['B', 'BODY-1', 'P8'], [$data['material']['f']['valve_type'], $data['material']['g']['parts']['body']['part'], $data['material']['g']['parts']['row8']['part']]);
        $this->assertSame(['EMP0017', '2024-01-19'], [$data['functional']['s']['kit_released']['by'], $data['functional']['s']['kit_released']['on']]);
        $this->assertSame(['EMP0005', ''], [$data['fat']['s']['shell_test']['by'], $data['functional']['s']['valve_calibration']['by']]);
        $this->assertSame('6 s', $data['functional']['g']['stroke']['open']['actual']);
        $this->assertSame(2, DB::table('asm_running_cards')->count());
        $this->assertNotSame('2300035', DB::table('asm_running_cards')->where('serial_no', 'V-2')->value('card_no'));
        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);
    }

    public function test_running_card_changes_of_december_2026(): void
    {
        // a card saved before the witnesses moved: shell / seat test sign-offs were on Functional tests
        DB::table('asm_running_cards')->insert(['unit' => 1, 'card_no' => '2600009', 'card_date' => '2026-12-01', 'wo_no' => self::WO, 'serial_no' => 'V-2',
            'data' => json_encode(['functional' => ['s' => ['seat_test' => ['by' => 'E0001', 'on' => '2026-12-02']]]]), 'created_at' => now(), 'updated_at' => now()]);
        $old = $this->floor()->cardData(DB::table('asm_running_cards')->where('serial_no', 'V-2')->first());
        $this->assertSame('E0001', $old['fat']['s']['seat_test']['by'], 'old witness shows on the pressure test');
        $this->assertArrayNotHasKey('seat_test', $old['functional']['s']);

        // valve type names the rows; Butterfly has no 4th and 8th row
        $grid = config('fcc_assembly_card.material.g.parts');
        $this->assertSame(['body' => 'Body', 'bonnet' => 'Disc', 'plug' => 'Drive Shaft', 'cage' => 'Stud', 'studs' => 'Nut', 'nuts' => 'Cover Plate'],
            FloorService::rows($grid, ['f' => ['valve_type' => 'B']]));
        $this->assertSame('Nut', FloorService::rows($grid, ['f' => ['valve_type' => 'G']])['row8']);
        $this->assertArrayNotHasKey('db_close', FloorService::cols(config('fcc_assembly_card.position.g.calibration')));

        $data = $this->floor()->cardData(null);
        $data['valve']['f']['act_serial'] = 'ACT-55';
        $data['material']['f']['valve_type'] = 'G';
        $data['material']['g']['parts']['seat']['heat'] = 'H-PLUG';
        $data['material']['g']['parts']['row8']['heat'] = 'H-NUT';
        $data['material']['x'] = [['component' => 'Gland', 'part' => 'P-9', 'mat' => '', 'heat' => 'H-9', 'unique' => '', 'ndt' => ''], array_fill_keys(['component', 'part', 'mat', 'heat', 'unique', 'ndt'], '')];
        $data['fat']['s']['packing_test'] = ['by' => 'E0001', 'on' => '2026-12-10'];
        $data['functional']['f']['observation'] = 'Smooth stroke';
        $data['functional']['f']['calibrated_by'] = 'E0001';
        $data['position']['g']['calibration']['50']['db_close'] = '0.4';
        $back = $this->floor()->cardData($this->floor()->saveCard(1, 'V-1', $data, $this->user));
        $this->assertSame('ACT-55', $back['valve']['f']['act_serial']);
        $this->assertSame('H-NUT', $back['material']['g']['parts']['row8']['heat']);
        $this->assertCount(1, $back['material']['x'], 'empty extra rows are dropped');
        $this->assertSame('E0001', $back['fat']['s']['packing_test']['by']);
        $this->assertSame('Smooth stroke', $back['functional']['f']['observation']);
        $this->assertSame('0.4', $back['position']['g']['calibration']['50']['db_close'], 'hidden column keeps its value');

        // switching to Butterfly clears the rows it does not use
        $back['material']['f']['valve_type'] = 'B';
        $switched = $this->floor()->cardData($this->floor()->saveCard(1, 'V-1', $back, $this->user));
        $this->assertSame('', $switched['material']['g']['parts']['seat']['heat']);
        $this->assertSame('', $switched['material']['g']['parts']['row8']['heat']);

        $bad = $switched;
        $bad['material']['f']['valve_type'] = 'X';
        $this->refused('material.f.valve_type', fn () => $this->floor()->saveCard(1, 'V-1', $bad, $this->user));
        $bad = $switched;
        $bad['functional']['f']['calibrated_by'] = 'NOBODY';
        $this->refused('functional.f.calibrated_by', fn () => $this->floor()->saveCard(1, 'V-1', $bad, $this->user));
        $bad = $switched;
        $bad['material']['x'][] = ['component' => '', 'part' => 'P-1', 'mat' => '', 'heat' => '', 'unique' => '', 'ndt' => ''];
        $this->refused('material.x.1.component', fn () => $this->floor()->saveCard(1, 'V-1', $bad, $this->user));
        $bad = $switched;
        $bad['material']['x'] = array_fill(0, 4, ['component' => 'C', 'part' => '', 'mat' => '', 'heat' => '', 'unique' => '', 'ndt' => '']);
        $this->refused('material.x', fn () => $this->floor()->saveCard(1, 'V-1', $bad, $this->user));

        $this->get(route('assembly.running-card.print', 'V-1'))->assertOk()->assertSee('Witnessed by')->assertSee('Packing leak test')->assertSee('Butterfly')
            ->assertSee('Cover Plate')->assertSee('Gland')->assertSee('Smooth stroke')->assertSee('ACT-55')->assertSee('Deadband %')->assertDontSee('Dead band closing');
    }

    public function test_part_picker_lists_issued_parts_and_fills_the_material_code(): void
    {
        DB::table('bom_part_numbers')->insert([
            ['part_number' => '1002007-M02008', 'mat_code' => 'M02008', 'description' => 'Plug 1in', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()],
            ['part_number' => '1003001-M05001', 'mat_code' => 'M05001', 'description' => 'Gland follower', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => 'ISS1', 'serial_no' => 'V-1', 'completed' => 0]);
        DB::table('str_issue_order_lines')->insert(['iss_no' => 'ISS1', 'sno' => 1, 'part_number' => '1002007-M02008', 'qty_required' => 1]);

        $this->assertSame(['1002007-M02008'], $this->floor()->partChoices('V-1')->pluck('part_number')->all());
        $found = $this->floor()->partChoices('V-1', '1003001 M05');
        $this->assertSame(['1002007-M02008', '1003001-M05001'], $found->pluck('part_number')->all());
        $this->assertFalse($found[1]->issued);

        Livewire::test(RunningCard::class)->call('openWo', self::WO)->call('pick', 'V-1')->assertSee('Choose the valve type')
            ->set('data.material.f.valve_type', 'G')->assertSee('Stem')
            ->set('data.material.g.parts.plug.part', '1002007-M02008')->assertSet('data.material.g.parts.plug.mat', 'M02008')
            ->call('addRow', 'material')->set('data.material.x.0.component', 'Gland')->set('data.material.x.0.part', '1003001-M05001')
            ->assertSet('data.material.x.0.mat', 'M05001')->call('save')->assertHasNoErrors();
        $saved = json_decode(DB::table('asm_running_cards')->where('serial_no', 'V-1')->value('data'), true);
        $this->assertSame('Gland', $saved['material']['x'][0]['component']);
        $this->assertSame('G', $saved['material']['f']['valve_type']);
    }
}

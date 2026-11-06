<?php

namespace Tests\Feature\Ppc;

use App\Support\UnitContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Ppc\Livewire\Orders;
use Modules\Ppc\Livewire\PaintIndex;
use Modules\Ppc\Livewire\PaintInstruments;
use Modules\Ppc\Livewire\PpcMasters;
use Modules\Ppc\Livewire\PpcReports;
use Modules\Ppc\Livewire\Rescheduling;
use Modules\Ppc\Livewire\Resources;
use Modules\Ppc\Livewire\ValidationPlan;
use Modules\Ppc\Services\AssemblyOrderService;
use Modules\Ppc\Services\PpcReportService;
use Modules\Ppc\Services\PpcService;
use Tests\TestCase;

class PpcTest extends TestCase
{
    use RefreshDatabase;

    private const WO = '260042DE';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-06 10:00:00');
        $this->loginAs($this->userWith(...array_keys(config('fcc_permissions.ppc'))));
        app(UnitContext::class)->set(1);
        DB::table('str_settings')->insert(['unit' => 1, 'open_month' => '2026-10-01']);
        foreach (['1' => 'Actuator Assembly', '2' => 'Actuator Painting', '3' => 'Accessories & Tubing', '4' => 'Hydro Test', '5' => 'Valve Assembly', '6' => 'Valve Painting'] as $code => $name) {
            DB::table('ppc_ao_types')->insert(['code' => $code, 'description' => $name, 'active' => true]);
            DB::table('ppc_variants')->insert(['ao_type' => $code, 'code' => '1', 'description' => "Variant {$code}", 'active' => true]);
        }
        DB::table('ppc_ao_statuses')->insert(['code' => '0', 'description' => 'Raised', 'active' => true]);
        foreach ([['V10', '5', 1, 7, 8, 10], ['V20', '5', 1, 3, 4, 5], ['V30', '5', 2, 1, 1, 1], ['P10', '6', 1, 2, 2, 3], ['B10', '1', 1, 7, 8, 10]] as [$code, $type, $level, $a, $b, $c]) {
            DB::table('ppc_activities')->insert(['code' => $code, 'ao_type' => $type, 'description' => "Step {$code}", 'variant_code' => '1', 'level' => $level, 'ref_docs' => 'DOC', 'active' => true]);
            DB::table('ppc_activity_leaddays')->insert(['code' => $code, 'inch1to4' => $a, 'inch6to14' => $b, 'inch16up' => $c, 'active' => true]);
        }
        $this->serial('260042-001-001', 4);
        $this->serial('260042-001-002', 3);
        $this->serial('260042-001-003', 8);
        $this->serial('260042-001-004', 16);
    }

    private function serial(string $serial, ?int $size, array $changes = []): void
    {
        $bom = 'B'.substr($serial, -3);
        DB::table('mrp_serials')->insert($changes + ['unit' => 1, 'wo_no' => self::WO, 'serial_no' => $serial, 'bom_no' => $bom, 'tag_no' => 'T', 'qty' => 1, 'issued_qty' => 0, 'status' => 2, 'manufacture_status' => 'Manufactured', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bom_assemblies')->insertOrIgnore(['bom_no' => $bom, 'wo_no' => self::WO, 'serial_no' => $serial, 'status' => 2, 'process_status' => 2, 'stage' => 'live', 'created_at' => now(), 'updated_at' => now()]);
        if ($size !== null) {
            DB::table('ppc_serial_specs')->insert(['wo_no' => self::WO, 'serial_no' => $serial, 'valve_size' => (string) $size, 'description' => "Valve {$size}"]);
        }
    }

    private function orders(): AssemblyOrderService
    {
        return app(AssemblyOrderService::class);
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

    private function line(string $code = 'V10', float $days = 7, string $witness = 'NA'): array
    {
        return ['code' => $code, 'witness' => $witness, 'lead_days' => $days];
    }

    private function raise(string $type, array $serials, array $lines = [], string $std = ''): array
    {
        return $this->orders()->raise(1, $type, self::WO, $serials, $lines ?: [$this->line()], '', $std, 'E1');
    }

    private function coating(string $type = '6', string $serial = '260042-001-001'): void
    {
        DB::table('ppc_paints')->insertOrIgnore(['code' => 'PNT1', 'description' => 'Epoxy', 'vol_solids' => 50, 'active' => true]);
        DB::table('ppc_coating_systems')->insertOrIgnore(['code' => 'CS001', 'coat_seq' => 1, 'paint_part' => 'PNT1', 'coats' => 1, 'dft' => 100, 'active' => true]);
        DB::table('ppc_paint_index')->insert(['wo_no' => self::WO, 'serial_no' => $serial, 'ao_type' => $type, 'coating_code' => 'CS001']);
    }

    public function test_only_serials_ready_for_an_order_are_offered(): void
    {
        $this->serial('260042-001-015', 4, ['wo_no' => 'STK0001']);
        $this->serial('260042-001-005', 4, ['spare' => true]);
        $this->serial('260042-001-006', 4, ['status' => 10]);
        $this->serial('260042-001-007', 4, ['status' => 4]);
        $this->serial('260042-001-008', 4, ['issued_qty' => 1]);
        $this->serial('260042-001-009', 4);
        DB::table('bom_assemblies')->where('bom_no', 'B009')->update(['stage' => 'draft']);

        $serials = array_column($this->orders()->serials(1, '5', self::WO), 'serial_no');
        $this->assertSame(['260042-001-001', '260042-001-002', '260042-001-003', '260042-001-004'], $serials);
        $this->assertSame([self::WO], $this->orders()->workOrders(1, '5', '2600'));
    }

    public function test_an_order_is_numbered_by_financial_year_and_unit(): void
    {
        $numbers = $this->raise('5', ['260042-001-001', '260042-001-002']);
        $this->assertSame(['AO26100001', 'AO26100002'], $numbers);
        $order = DB::table('ppc_assembly_orders')->where('ao_no', 'AO26100001')->first();
        $this->assertSame(['5', self::WO, '260042-001-001', '0', 7.0], [$order->ao_type, $order->wo_no, $order->serial_no, $order->status, (float) $order->total_lead_days]);
        $this->assertSame(10, (int) DB::table('ppc_assembly_order_lines')->where('order_id', $order->id)->value('seq'));
    }

    public function test_a_serial_gets_one_order_per_type_and_can_go_on_to_the_next_step(): void
    {
        $this->raise('5', ['260042-001-001']);
        $this->refused('serials', fn () => $this->raise('5', ['260042-001-001']));
        $this->assertNotContains('260042-001-001', array_column($this->orders()->serials(1, '5', self::WO), 'serial_no'));

        $this->assertContains('260042-001-001', array_column($this->orders()->serials(1, '4', self::WO), 'serial_no'));
        $this->assertCount(1, $this->raise('4', ['260042-001-001']));
    }

    public function test_serials_of_different_size_bands_cannot_share_an_order(): void
    {
        $this->refused('serials', fn () => $this->orders()->check('5', ['260042-001-001', '260042-001-003'], ''));
        $this->assertSame('inch1to4', $this->orders()->check('5', ['260042-001-001', '260042-001-002'], ''));
    }

    public function test_a_sixteen_inch_valve_can_have_an_order(): void
    {
        $this->assertSame('inch16up', $this->orders()->check('5', ['260042-001-004'], ''));
    }

    public function test_an_unknown_size_is_refused(): void
    {
        $this->serial('260042-001-010', null);
        $this->refused('serials', fn () => $this->orders()->check('5', ['260042-001-010'], ''));
    }

    public function test_a_size_with_an_inch_mark_is_read(): void
    {
        DB::table('ppc_serial_specs')->where('serial_no', '260042-001-001')->update(['valve_size' => '12"']);
        $this->assertSame('12', $this->orders()->size('260042-001-001'));
    }

    public function test_lead_days_follow_the_size_band(): void
    {
        $level1 = fn (string $band) => array_column($this->orders()->activities('5', $band, true), 'lead_days', 'code');
        $this->assertSame(['V10' => 7.0, 'V20' => 3.0], $level1('inch1to4'));
        $this->assertSame(['V10' => 8.0, 'V20' => 4.0], $level1('inch6to14'));
        $this->assertSame(['V10' => 10.0, 'V20' => 5.0], $level1('inch16up'));
        $this->assertCount(3, $this->orders()->activities('5', 'inch1to4', false));
        $this->assertSame(['V30'], array_column($this->orders()->activities('5', 'inch1to4', false, 'V30'), 'code'));
    }

    public function test_a_special_actuator_is_raised_alone_with_its_size(): void
    {
        $this->refused('serials', fn () => $this->orders()->check('1', ['260042-001-001', '260042-001-002'], 'A'));
        $this->refused('stdCol', fn () => $this->orders()->check('1', ['260042-001-001'], ''));
        $this->assertSame('inch1to4', $this->orders()->check('1', ['260042-001-001'], 'A'));
    }

    public function test_a_standard_actuator_needs_no_size(): void
    {
        foreach (['001', '002'] as $n) {
            DB::table('bom_assembly_lines')->insert(['bom_no' => "B{$n}", 'sno' => 1, 'part_number' => 'ACT-1', 'qty' => 1]);
        }
        DB::table('ppc_actuator_parts')->insert(['part_number' => 'ACT-1', 'act_size' => 'C', 'travel' => '3']);
        $this->assertSame('inch1to4', $this->orders()->check('1', ['260042-001-001', '260042-001-002'], ''));

        $order = (object) ['ao_type' => '1', 'serial_no' => '260042-001-001', 'std_time_col' => null];
        $this->assertSame(['actuator', 'CE'], $this->orders()->stdColumn($order));   // size C with travel above 2.5
        DB::table('ppc_actuator_parts')->update(['travel' => '2']);
        $this->assertSame(['actuator', 'C'], $this->orders()->stdColumn($order));
    }

    public function test_valve_standard_time_follows_the_size(): void
    {
        $col = function (int $size) {
            DB::table('ppc_serial_specs')->where('serial_no', '260042-001-001')->update(['valve_size' => (string) $size]);

            return $this->orders()->stdColumn((object) ['ao_type' => '5', 'serial_no' => '260042-001-001', 'std_time_col' => null])[1];
        };
        $this->assertSame(['Inch1_2', 'Inch3_4', 'Inch6_8', 'Inch10_12', 'Inch14_16', 'Inch18_24'], [$col(2), $col(4), $col(6), $col(12), $col(14), $col(20)]);
    }

    public function test_painting_needs_a_paint_index(): void
    {
        $this->refused('serials', fn () => $this->raise('6', ['260042-001-001'], [$this->line('P10', 2)]));
        $this->assertSame(0, DB::table('ppc_assembly_orders')->count());

        $this->coating();
        $this->raise('6', ['260042-001-001'], [$this->line('P10', 2)]);
        $this->assertSame('CS001', DB::table('ppc_assembly_orders')->value('coating_code'));
    }

    public function test_one_serial_without_paint_index_stops_the_whole_batch(): void
    {
        $this->coating();
        $this->refused('serials', fn () => $this->raise('6', ['260042-001-001', '260042-001-002'], [$this->line('P10', 2)]));
        $this->assertSame(0, DB::table('ppc_assembly_orders')->count());
    }

    public function test_bad_steps_are_refused(): void
    {
        $this->refused('lines', fn () => $this->orders()->raise(1, '5', self::WO, ['260042-001-001'], [], '', '', 'E1'));
        $this->refused('lines', fn () => $this->raise('5', ['260042-001-001'], [$this->line(), $this->line()]));
        $this->refused('lines', fn () => $this->raise('5', ['260042-001-001'], [$this->line('V10', 7, '')]));
        $this->refused('lines.0.lead_days', fn () => $this->raise('5', ['260042-001-001'], [$this->line('V10', -1)]));
    }

    public function test_the_screen_raises_an_order_for_the_serials_picked(): void
    {
        $screen = Livewire::test(Orders::class)->set('type', '5')->assertSee(self::WO)->call('chooseWo', self::WO)->assertSee('260042-001-002')
            ->call('freeze')->assertHasErrors('serials')
            ->set('picked.0', true)->set('picked.1', true)->call('freeze')->assertHasNoErrors()->assertSee('Step V10')->assertSee('Step V20')->assertDontSee('Step V30');
        $screen->call('moveLine', 1, -1);
        $this->assertSame(['V20', 'V10'], array_column($screen->get('lines'), 'code'));
        $screen->set('activityTerm', 'V30')->call('findActivities')->set('extraPicked.0', true)->call('addActivities');
        $this->assertSame(['V20', 'V10', 'V30'], array_column($screen->get('lines'), 'code'));
        $screen->call('removeLine', 2)->set('lines.0.lead_days', '6')->set('lines.1.witness', 'W1')->set('notes', 'Rush')->call('save')->assertHasNoErrors()->assertSee('2 orders raised: AO26100001 to AO26100002.');

        $order = DB::table('ppc_assembly_orders')->where('ao_no', 'AO26100002')->first();
        $this->assertSame([13.0, 'Rush'], [(float) $order->total_lead_days, $order->notes]);
        $this->assertSame(['V20', 'V10'], DB::table('ppc_assembly_order_lines')->where('order_id', $order->id)->orderBy('seq')->pluck('activity_code')->all());
        $this->assertSame('W1', DB::table('ppc_assembly_order_lines')->where('order_id', $order->id)->where('activity_code', 'V10')->value('witness'));
        Livewire::test(Orders::class)->assertSee('AO26100002')->set('fTerm', 'AO26100001')->assertDontSee('AO26100002');
    }

    public function test_the_order_prints_with_its_flow_and_coats(): void
    {
        $this->coating();
        DB::table('ppc_std_times_valve')->insert(['code' => 'P10', 'Inch3_4' => 45, 'active' => true]);
        $this->raise('6', ['260042-001-001'], [$this->line('P10', 2, 'W2')]);
        $id = DB::table('ppc_assembly_orders')->value('id');

        $this->get(route('ppc.orders.print', $id))->assertOk()->assertSee('Valve Painting Order')->assertSee('AO26100001')->assertSee('Valve Assembly / -')->assertSee('Valve 4')->assertSee('Step P10')->assertSee('W2')->assertSee('45')->assertSee('CS001')->assertSee('200'); // WFT = 100 x 100 / 50
    }

    public function test_an_order_of_another_unit_does_not_print(): void
    {
        $id = DB::table('ppc_assembly_orders')->insertGetId(['unit' => 2, 'ao_no' => 'AO26200001', 'ao_type' => '5', 'ao_date' => '2026-11-06', 'wo_no' => 'W', 'serial_no' => 'S']);
        $this->get(route('ppc.orders.print', $id))->assertNotFound();
    }

    public function test_paint_index_keeps_one_coating_per_serial_and_type(): void
    {
        DB::table('ppc_coating_systems')->insert([['code' => 'CS1', 'coat_seq' => 1, 'paint_part' => 'P'], ['code' => 'CS2', 'coat_seq' => 1, 'paint_part' => 'P']]);
        $ppc = app(PpcService::class);
        $ppc->saveIndex(self::WO, '260042-001-001', '6', 'CS1', 'E1');
        $this->refused('serial', fn () => $ppc->saveIndex(self::WO, '260042-001-001', '6', 'CS2', 'E1'));
        $ppc->saveIndex(self::WO, '260042-001-001', '2', 'CS2', 'E1');
        $this->assertSame(2, DB::table('ppc_paint_index')->count());
        $this->refused('coating', fn () => $ppc->saveIndex(self::WO, '260042-001-002', '6', 'NOPE', 'E1'));
        $this->refused('serial', fn () => $ppc->saveIndex(self::WO, 'NOPE', '6', 'CS1', 'E1'));

        $id = DB::table('ppc_paint_index')->where('ao_type', '6')->value('id');
        Livewire::test(PaintIndex::class)->call('edit', $id)->set('coating', 'CS2')->call('save')->assertHasNoErrors()->assertSee('Data updated.');
        $this->assertSame('CS2', DB::table('ppc_paint_index')->where('id', $id)->value('coating_code'));
    }

    public function test_a_bad_row_stops_the_whole_paint_upload(): void
    {
        DB::table('ppc_coating_systems')->insert(['code' => 'CS1', 'coat_seq' => 1, 'paint_part' => 'P']);
        $ppc = app(PpcService::class);
        $this->refused('serial', fn () => $ppc->uploadIndex([[self::WO, '260042-001-001', '6', 'CS1'], [self::WO, 'NOPE', '6', 'CS1']], 'E1'));
        $this->assertSame(0, DB::table('ppc_paint_index')->count());
        $this->assertSame(1, $ppc->uploadIndex([[self::WO, '260042-001-001', '6', 'CS1']], 'E1'));
    }

    public function test_an_excel_upload_reads_below_the_heading(): void
    {
        DB::table('ppc_coating_systems')->insert(['code' => 'CS1', 'coat_seq' => 1, 'paint_part' => 'P']);
        $file = UploadedFile::fake()->createWithContent('index.csv', "WO,Serial,Type,Coating\n".self::WO.",260042-001-001,6,CS1\n");
        Livewire::test(PaintIndex::class)->set('sheet', $file)->call('upload')->assertHasNoErrors()->assertSee('1 rows uploaded.');
        $this->assertSame('CS1', DB::table('ppc_paint_index')->value('coating_code'));
    }

    public function test_ms5c_can_only_move_to_today_or_later(): void
    {
        $ppc = app(PpcService::class);
        $this->refused('date', fn () => $ppc->reschedule(self::WO, '260042-001-001', '2026-11-05', 'E1'));
        $this->refused('date', fn () => $ppc->reschedule(self::WO, '260042-001-001', 'not a date', 'E1'));
        $this->refused('serial', fn () => $ppc->reschedule(self::WO, 'NOPE', '2026-12-01', 'E1'));
        $ppc->reschedule(self::WO, '260042-001-001', '2026-11-06', 'E1');
        $ppc->reschedule(self::WO, '260042-001-001', '2026-12-01', 'E1');
        $this->assertSame(1, DB::table('ppc_ms5c_reschedules')->count());
        $this->assertSame('2026-12-01', (string) DB::table('ppc_ms5c_reschedules')->value('ms5c_date'));
    }

    public function test_reschedule_list_leaves_out_finished_serials(): void
    {
        $this->serial('260042-001-011', 4, ['status' => 3]);
        $this->serial('260042-001-012', 4, ['status' => 10]);
        $this->serial('260042-001-013', 4, ['issued_qty' => 1]);
        $this->serial('260042-001-014', 4);
        DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => 'ISS1', 'serial_no' => '260042-001-014', 'completed' => 5, 'status' => 0, 'ord_qty' => 1, 'comp_qty' => 0, 'iss_date' => '2026-10-01']);

        $serials = app(PpcService::class)->reschedulable(1)->pluck('serial_no')->all();
        $this->assertSame(['260042-001-001', '260042-001-002', '260042-001-003', '260042-001-004'], $serials);
        Livewire::test(Rescheduling::class)->call('save')->assertHasErrors('serial')
            ->call('pick', self::WO, '260042-001-002', null)->set('date', '2026-12-10')->call('save')->assertHasNoErrors()->assertSee('260042-001-002 rescheduled.')->assertSee('10-12-2026');
    }

    public function test_an_excel_date_number_is_read_as_a_date(): void
    {
        $this->assertSame(1, app(PpcService::class)->uploadReschedule([[self::WO, '260042-001-001', 46357]], 'E1')); // 1 Dec 2026
        $this->assertSame('2026-12-01', (string) DB::table('ppc_ms5c_reschedules')->value('ms5c_date'));
    }

    public function test_validation_test_is_planned_then_closed_with_its_report(): void
    {
        DB::table('ppc_test_types')->insert(['code' => '1', 'description' => 'Additional Validation Test']);
        DB::table('ppc_test_descriptions')->insert(['code' => '01', 'description' => 'Flow Test', 'type_code' => '1', 'active' => true]);
        $screen = Livewire::test(ValidationPlan::class)->call('raise')->assertHasErrors('request.wo_no')
            ->set('request.wo_no', self::WO)->set('request.serial_no', 'NOPE')->set('request.test_type', '1')->set('request.test_code', '01')->call('raise')->assertHasErrors('request.serial_no')
            ->set('request.serial_no', '260042-001-001')->call('raise')->assertHasNoErrors()->assertSee('Flow Test')->assertSee('Request raised');
        $this->refused('request.test_code', fn () => app(PpcService::class)->raiseValidation(['wo_no' => self::WO, 'serial_no' => '260042-001-001', 'test_type' => '1', 'test_code' => '01', 'requested_by' => 'FCC'], 'E1'));

        $id = DB::table('ppc_validations')->value('id');
        $screen->set("planDates.{$id}", '2026-11-05')->call('savePlan', $id)->assertHasErrors('plan');
        $screen->set("planDates.{$id}", '2026-11-20')->call('savePlan', $id)->assertHasNoErrors()->assertSee('20-11-2026');
        $screen->call('saveReport', $id)->assertHasErrors('report');
        $screen->set("reports.{$id}", 'R-1')->set("refers.{$id}", 'NOPE')->call('saveReport', $id)->assertHasErrors('report');
        $screen->set("refers.{$id}", '260042-001-002')->call('saveReport', $id)->assertHasNoErrors()->assertSee('Completed');
        $this->assertSame('R-1', DB::table('ppc_validations')->value('report_no'));
    }

    public function test_resource_dates_cannot_be_today(): void
    {
        DB::table('bom_part_numbers')->insert(['part_number' => 'RES-1', 'description' => 'Press', 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ppc_res_groups')->insert(['code' => '1', 'description' => 'Tools']);
        DB::table('ppc_res_sub_groups')->insert(['group_code' => '1', 'code' => '2', 'description' => 'Presses']);
        DB::table('ppc_calib_statuses')->insert(['code' => '1', 'description' => 'Good']);
        $screen = Livewire::test(Resources::class)->call('save')->assertHasErrors('form.part_number')
            ->set('form.part_number', 'RES-1')->set('form.group_code', '1')->set('form.sub_group_code', '2')->set('form.capability', '100T')->set('form.calib_status', '1')->set('form.next_assess_on', '2026-11-06')->set('form.replace_on', '2027-01-01')
            ->call('save')->assertHasErrors('form.next_assess_on');
        $screen->set('form.next_assess_on', '2026-12-01')->set('form.max_flag', true)->call('save')->assertHasNoErrors()->assertSee('Press')->assertSee('Presses');

        $rows = app(PpcReportService::class)->run('capability', ['state' => 'max'])['rows'];
        $this->assertSame(['RES-1', '100T', 'Good', 'Max'], [$rows[0]['part'], $rows[0]['capability'], $rows[0]['calibration'], $rows[0]['max']]);
        $screen->call('edit', DB::table('ppc_resources')->value('id'))->set('form.capability', '200T')->set('form.max_flag', false)->call('save')->assertHasNoErrors();
        $this->assertSame(1, DB::table('ppc_resources')->count());
        $this->assertCount(0, app(PpcReportService::class)->run('capability', ['state' => 'max'])['rows']);
    }

    public function test_paint_instruments_have_one_plan_a_month_and_a_change_is_a_revision(): void
    {
        DB::table('ppc_inst_types')->insert(['code' => '1', 'description' => 'Painting condition']);
        $line = ['inst_type' => '1', 'equipment' => 'GAUGE-1', 'calibrated_on' => '2026-10-01', 'due_on' => '2027-10-01'];
        $ppc = app(PpcService::class);
        $this->refused('lines', fn () => $ppc->saveInstruments(null, '2026-11-06', [], 'E1'));
        $this->refused('lines.0.inst_type', fn () => $ppc->saveInstruments(null, '2026-11-06', [['inst_type' => ''] + $line], 'E1'));
        $this->refused('lines.0.equipment', fn () => $ppc->saveInstruments(null, '2026-11-06', [['due_on' => ''] + $line], 'E1'));

        $this->assertSame('PI26110001', $ppc->saveInstruments(null, '2026-11-06', [$line], 'E1'));
        $this->refused('date', fn () => $ppc->saveInstruments(null, '2026-11-20', [$line], 'E1'));
        $this->assertSame('PI26120002', $ppc->saveInstruments(null, '2026-12-01', [$line], 'E1'));

        $id = DB::table('ppc_paint_instruments')->where('pi_no', 'PI26110001')->value('id');
        Livewire::test(PaintInstruments::class)->call('edit', $id)->call('addLine')->set('lines.1.inst_type', '1')->set('lines.1.equipment', 'GAUGE-2')->set('lines.1.calibrated_on', '2026-10-01')->set('lines.1.due_on', '2027-10-01')->call('save')->assertHasNoErrors()->assertSee('PI26110001-01 saved.');
        $this->assertSame(2, DB::table('ppc_paint_instrument_lines')->where('plan_id', $id)->count());
        $this->assertSame('PI26110001-02', $ppc->saveInstruments($id, '2026-11-06', [$line], 'E1'));
    }

    public function test_ms5c_report_adds_the_lead_days_to_ms4c(): void
    {
        DB::table('ppc_schedule_dates')->insert(['wo_no' => self::WO, 'serial_no' => '260042-001-001', 'ms4b' => '2026-11-02', 'hydro_days' => 3, 'accessory_days' => 2, 'assembly_days' => 5, 'ppc_days' => 10]);
        DB::table('ppc_ms5c_reschedules')->insert(['wo_no' => self::WO, 'serial_no' => '260042-001-001', 'ms5c_date' => '2026-12-01']);
        DB::table('mrp_serials')->where('serial_no', '260042-001-002')->update(['assembly_date' => '2026-12-15']);
        DB::table('mrp_serials')->where('serial_no', '260042-001-003')->update(['assembly_date' => '2026-11-03', 'status' => 3]);

        $result = app(PpcReportService::class)->run('ms5c', []);
        $this->assertSame(['260042-001-001', '260042-001-002'], $result['rows']->pluck('serial')->all());
        $row = $result['rows'][0];
        $this->assertSame(['02-11-2026', '12-11-2026', 10, '01-12-2026'], [$row['ms4c'], $row['ms5c'], $row['total'], $row['rescheduled']]);
        $this->assertSame(46, $row['week']);

        $this->assertCount(1, app(PpcReportService::class)->run('ms5c', ['month' => '2026-12-01'])['rows']);
        $this->assertSame(['2026-12-01', '2026-11-01'], array_keys(app(PpcReportService::class)->months()));
        $weeks = app(PpcReportService::class)->run('ms5c_weeks', [])['rows'];
        $this->assertSame([['Nov 2026', 46, 1.0], ['Dec 2026', 51, 1.0]], $weeks->map(fn ($w) => [$w['month'], $w['week'], $w['qty']])->all());
    }

    public function test_ms5c_weeks_count_like_the_desktop(): void
    {
        $week = app(PpcReportService::class);
        $this->assertSame(1, $week->week(Carbon::parse('2026-01-03')));   // the Saturday after 1 January
        $this->assertSame(2, $week->week(Carbon::parse('2026-01-04')));   // weeks start on Sunday
        $this->assertSame(53, $week->week(Carbon::parse('2026-12-31')));
    }

    public function test_masters_can_be_added_only_with_the_right(): void
    {
        Livewire::test(PpcMasters::class)->set('master', 'colours')->call('create')->set('form.code', '7')->set('form.description', 'RAL 9005')->set('form.active', true)->call('save')->assertHasNoErrors()->assertSee('RAL 9005');
        Livewire::test(PpcMasters::class)->set('master', 'colours')->call('create')->set('form.code', '7')->set('form.description', 'Copy')->call('save')->assertHasErrors('form.code');
        Livewire::test(PpcMasters::class)->set('master', 'leaddays')->call('create')->set('form.code', 'B10')->set('form.inch1to4', '1.5')->set('form.inch6to14', '2')->set('form.inch16up', '3')->call('save')->assertHasErrors('form.code');
        foreach (array_keys(config('fcc_ppc_masters')) as $master) {
            Livewire::test(PpcMasters::class)->set('master', $master)->assertOk();
        }

        $this->loginAs($this->userWith('ppc.view'));
        Livewire::test(PpcMasters::class)->call('create')->assertForbidden();
        Livewire::test(Orders::class)->call('chooseWo', self::WO)->assertForbidden();
    }

    public function test_every_screen_opens(): void
    {
        foreach (['ppc.orders', 'ppc.paint-index', 'ppc.validation', 'ppc.resources', 'ppc.rescheduling', 'ppc.masters', 'ppc.paint-instruments', 'ppc.reports'] as $route) {
            $this->get(route($route))->assertOk();
        }
        foreach (array_keys(PpcReportService::REPORTS) as $report) {
            Livewire::test(PpcReports::class)->set('report', $report)->assertOk();
        }
        $this->loginAs($this->userWith());
        $this->get(route('ppc.orders'))->assertForbidden();
    }
}

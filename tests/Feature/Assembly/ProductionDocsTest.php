<?php

namespace Tests\Feature\Assembly;

use App\Models\User;
use App\Support\UnitContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Assembly\Livewire\Reports;
use Modules\Assembly\Livewire\TestCertificate;
use Modules\Assembly\Services\CertificateService;
use Modules\Assembly\Services\FloorService;
use Modules\Assembly\Services\ReportService;
use Tests\TestCase;

/** Plan step 2b: valve test certificate, running card and certificate prints, assembly reports. */
class ProductionDocsTest extends TestCase
{
    use RefreshDatabase;

    private const WO = '260070DE';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->user = $this->userWith(...array_keys(config('fcc_permissions.assembly')));
        $this->user->forceFill(['empcode' => 'E0001', 'name' => 'Ravi Kumar'])->save();
        $this->loginAs($this->user);
        app(UnitContext::class)->set(1);
        DB::table('customers')->insert(['id' => 1, 'code' => '0001', 'company_name' => 'Alpha Refineries', 'created_at' => now(), 'updated_at' => now()]);
        $wo = DB::table('work_orders')->insertGetId(['unit' => 1, 'wo_no' => self::WO, 'wo_type_id' => 1, 'wo_date' => '2026-11-01', 'issue_date' => '2026-11-01', 'customer_id' => 1,
            'loi_no' => 'L', 'customer_po_no' => 'PO-77', 'customer_po_date' => '2026-11-01', 'po_receipt_date' => '2026-11-01', 'currency_id' => 1, 'exchange_factor' => 1,
            'valve_qty' => 2, 'spare_qty' => 0, 'total_value' => 1, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['V-1', 'V-2'] as $i => $serial) {
            DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => self::WO, 'serial_no' => $serial, 'tag_no' => "FV-{$i}", 'bom_no' => 'B-1', 'qty' => 1, 'issued_qty' => 1, 'status' => 2,
                'assembly_date' => '2026-12-05', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('work_order_lines')->insert(['work_order_id' => $wo, 'item_no' => $i + 1, 'serial_no' => $serial, 'kind' => 'valve', 'description' => 'Globe valve', 'quantity' => 1,
                'unit_price' => 1000, 'po_sl_no' => '10', 'spec' => json_encode(['CV' => '12']), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('bom_assembly_lines')->insert([['bom_no' => 'B-1', 'sno' => 1, 'part_number' => '1063-ACT-40', 'qty' => 1, 'part_type' => 'P', 'lead_days' => 0],
            ['bom_no' => 'B-1', 'sno' => 2, 'part_number' => 'CL-9', 'qty' => 2, 'part_type' => 'X', 'lead_days' => 0]]);
        DB::table('bom_part_numbers')->insert(['part_number' => '1063-ACT-40', 'description' => 'Pneumatic actuator PA-40', 'created_at' => now(), 'updated_at' => now()]);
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

    private function card(string $serial, array $signoffs = []): void
    {
        $floor = app(FloorService::class);
        $data = $floor->cardData(null);
        $data['fat']['g']['tests']['shell']['pressure'] = '30 bar';
        foreach ($signoffs as $k) {
            $data[array_key_exists($k, config('fcc_assembly_card.fat.s')) ? 'fat' : 'functional']['s'][$k] = ['by' => 'E0001', 'on' => '2026-12-08'];
        }
        $floor->saveCard(1, $serial, $data, $this->user);
    }

    private function wipStatus(string $serial): string
    {
        return app(ReportService::class)->wip(1, '2026-12-01', '2026-12-31')->firstWhere('Serial number', $serial)['Assembly status'];
    }

    public function test_certificate_needs_the_running_card_and_is_numbered_per_work_order(): void
    {
        $vtc = app(CertificateService::class);
        $this->refused('serial', fn () => $vtc->create(1, 'V-1', $this->user));
        $this->card('V-1');
        $this->card('V-2');
        $this->assertSame('VTC/'.self::WO.'/001', $vtc->create(1, 'V-2', $this->user)->vtc_no);
        $this->assertSame('VTC/'.self::WO.'/002', $vtc->create(1, 'V-1', $this->user)->vtc_no);
        $this->refused('serial', fn () => $vtc->create(1, 'V-1', $this->user));

        $vtc->saveChecks(1, 'V-1', ['weight' => ['ref_doc' => 'WT-01', 'result' => '42 kg']], $this->user);
        $this->assertSame('42 kg', $vtc->checks(DB::table('asm_test_certificates')->where('serial_no', 'V-1')->first())['weight']['result']);

        $this->get(route('assembly.vtc.print', 'V-1'))->assertOk()->assertSee('Valve Test Certificate')->assertSee('VTC/'.self::WO.'/002')
            ->assertSee('30 bar')->assertSee('42 kg')->assertSee('Alpha Refineries')->assertSee('PO-77');
        $this->get(route('assembly.running-card.print', 'V-1'))->assertOk()->assertSee('Assembly Running Card')->assertSee('2600001')->assertSee('30 bar');
        $this->get(route('assembly.running-card.print', 'NOPE'))->assertNotFound();
    }

    public function test_wip_report_follows_the_assembly_stages(): void
    {
        $floor = app(FloorService::class);
        $this->assertSame('', $this->wipStatus('V-1'));
        $floor->saveWip(1, 'V-1', ['receipt' => true, 'receipt_on' => '2026-12-01'], $this->user, true);
        $row = app(ReportService::class)->wip(1, '2026-12-01', '2026-12-31')->firstWhere('Serial number', 'V-1');
        $this->assertSame('c. Kit', $row['Assembly status']);
        $this->assertSame(19, $row['Lead days']);
        $this->assertSame('b. 11 - 30 Days', $row['Lead group']);
        $this->assertSame('Alpha Refineries', $row['Customer']);

        $this->card('V-1', ['valve_assembled']);
        $this->assertSame('a. Valve sub assembly completed', $this->wipStatus('V-1'));
        $this->card('V-1', ['valve_assembled', 'seat_test', 'valve_calibration']);
        $this->assertSame('e. Accessories completed', $this->wipStatus('V-1'));
        $floor->saveWip(1, 'V-1', ['receipt' => true, 'receipt_on' => '2026-12-01', 'valve_paint_na' => true], $this->user, false);
        $this->assertSame('f. Assembly completed', $this->wipStatus('V-1'));

        DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => 'ISS2600011', 'order_no' => self::WO, 'serial_no' => 'V-1', 'iss_date' => '2026-12-01', 'iss_type' => 0, 'system_generated' => true,
            'ord_qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('asm_aans')->insert(['unit' => 1, 'aan_no' => 'AAN2600001', 'aan_date' => '2026-12-10', 'iss_no' => 'ISS2600011', 'wo_no' => self::WO, 'serial_no' => 'V-1', 'qty_recd' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('h. AIR raised', $this->wipStatus('V-1'));
        DB::table('asm_aans')->update(['init_acc_qty' => 1, 'qty_acc' => 1]);
        $this->assertSame('j. Ready for FG', $this->wipStatus('V-1'));

        $this->assertNull(app(ReportService::class)->wip(1, '2026-11-01', '2026-11-30')->firstWhere('Serial number', 'V-1'), 'outside the MS-4B period');
    }

    public function test_actuator_spare_and_sub_assembly_lists(): void
    {
        $reports = app(ReportService::class);
        $act = $reports->actuators(1);
        $this->assertSame(['V-1', 'V-2'], $act->pluck('Serial number')->all());
        $this->assertSame('Pneumatic actuator PA-40', $act->first()['Description']);
        DB::table('mrp_serials')->where('serial_no', 'V-2')->update(['despatch_qty' => 1]);
        $this->assertSame(['V-1'], $reports->actuators(1)->pluck('Serial number')->all(), 'despatched serials drop out');

        DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => 'ISS2600012', 'order_no' => self::WO, 'serial_no' => 'V-1', 'iss_date' => '2026-12-01', 'iss_type' => 3, 'system_generated' => false,
            'part_number' => '1063-ACT-40', 'ord_qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('str_issue_order_lines')->insert(['iss_no' => 'ISS2600012', 'sno' => 1, 'part_number' => 'SP-5', 'qty_required' => 3, 'qty_issued' => 3]);
        $spares = $reports->spares(1, ['serial' => 'V-1']);
        $this->assertEqualsCanonicalizing(['SP-5', 'CL-9'], $spares->pluck('Part number')->all());
        $this->assertSame('PO-77', $spares->first()['Customer PO']);
        $this->assertSame(['CL-9'], $reports->spares(1, ['part' => 'CL'])->pluck('Part number')->unique()->values()->all());

        DB::table('asm_aans')->insert(['unit' => 1, 'aan_no' => 'AAN2600002', 'aan_date' => '2026-12-12', 'iss_no' => 'ISS2600012', 'wo_no' => self::WO, 'serial_no' => 'V-1', 'qty_recd' => 1,
            'act_serial_no' => 'ACT-001', 'created_at' => now(), 'updated_at' => now()]);
        $sub = $reports->subAssembly(1, '2026-12-01', '2026-12-31');
        $this->assertSame('ACT-001', $sub->first()['Actuator serial number']);
        $this->assertSame('Sub assembly', $sub->first()['Order type']);
    }

    public function test_screens_render_export_and_refuse_view_only_users(): void
    {
        $this->card('V-1');
        Livewire::test(TestCertificate::class)->call('openWo', self::WO)->assertSee('V-1')->call('make', 'V-1')->assertHasNoErrors()->assertSee('VTC/'.self::WO.'/001')
            ->set('checks.paint.result', 'OK')->call('save')->assertHasNoErrors();
        Livewire::test(TestCertificate::class)->call('make', 'V-2')->assertHasErrors('serial');
        Livewire::test(Reports::class)->set('from', '2026-12-01')->set('to', '2026-12-31')->call('show')->assertSee('V-1')
            ->set('report', 'actuators')->call('show')->assertSee('1063-ACT-40')
            ->set('to', '2026-11-01')->set('report', 'wip')->call('show')->assertHasErrors('to');
        Livewire::test(Reports::class)->set('report', 'spares')->call('export')->assertFileDownloaded('Spare-part-numbers-20261220.csv');
        $this->get(route('assembly.vtc'))->assertOk();
        $this->get(route('assembly.reports'))->assertOk();

        $this->loginAs($this->userWith('assembly.view'));
        Livewire::test(TestCertificate::class)->call('openWo', self::WO)->call('make', 'V-1')->assertForbidden();
    }
}

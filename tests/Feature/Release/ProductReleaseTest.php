<?php

namespace Tests\Feature\Release;

use App\Models\User;
use App\Support\UnitContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Release\Livewire\Ms6cRescheduling;
use Modules\Release\Livewire\ReleaseReports;
use Modules\Release\Livewire\ShipDays;
use Modules\Release\Livewire\ShipmentLots;
use Modules\Release\Services\ReleaseReportService;
use Modules\Release\Services\ReleaseService;
use Tests\TestCase;

/** Plan step 3: shipment lots, MS-6C rescheduling, FG-to-ship days, despatch import and the Product Release reports. */
class ProductReleaseTest extends TestCase
{
    use RefreshDatabase;

    private const WO = '260080DE';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->user = $this->userWith(...array_keys(config('fcc_permissions.release')));
        $this->user->forceFill(['empcode' => 'E0001'])->save();
        $this->loginAs($this->user);
        app(UnitContext::class)->set(1);
        // serial, spare, qty, fg, despatched, status, hold, ms4b
        foreach ([['V-1', false, 1, 1, 0, 10, 'R', '2026-12-01'], ['V-2', false, 1, 1, 0, 10, 'R', '2026-12-03'], ['V-3', false, 1, 0, 0, 2, 'E', '2026-12-02'],
            ['V-4', false, 1, 1, 1, 10, 'R', '2026-11-02'], ['V-5', false, 1, 0, 0, 4, 'R', '2026-12-02'], ['SP-1', true, 2, 0, 0, 0, 'R', '2026-12-05']] as [$serial, $spare, $qty, $fg, $desp, $status, $hold, $ms4b]) {
            DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => self::WO, 'serial_no' => $serial, 'tag_no' => "FV-{$serial}", 'spare' => $spare, 'qty' => $qty, 'issued_qty' => $qty, 'fg_qty' => $fg, 'despatch_qty' => $desp,
                'status' => $status, 'hold_status' => $hold, 'manufacture_status' => 'Manufactured', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ppc_schedule_dates')->insert(['wo_no' => self::WO, 'serial_no' => $serial, 'ms4b' => $ms4b, 'ppc_days' => 10, 'shipment_days' => 5, 'ms6b' => '2026-12-28']);
        }
        foreach ([['ISS2600021', 'V-1', 1], ['ISS2600022', 'V-2', 1], ['ISS2600024', 'V-4', 1]] as [$no, $serial, $acc]) {
            DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => $no, 'order_no' => self::WO, 'serial_no' => $serial, 'iss_date' => '2026-12-02', 'iss_type' => 0, 'system_generated' => true,
                'ord_qty' => 1, 'comp_qty' => 1, 'acc_qty' => $acc, 'completed' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('rel_fg_ship_days')->insert(['wo_type_code' => 'DE', 'fg_to_pack' => 3, 'pack_to_ship' => 4, 'created_at' => now(), 'updated_at' => now()]);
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

    public function test_ms_dates_follow_the_ppc_rule_and_reschedules(): void
    {
        $this->assertSame('DE', ReleaseService::typeCode(self::WO));
        $s = app(ReleaseService::class);
        $v1 = $s->serials(1, ['serial' => 'V-1'])->first();
        $this->assertSame(['2026-12-01', '2026-12-11', '2026-12-16', '2026-12-28'], [$v1->ms4, $v1->ms5, $v1->ms6c, $v1->ms6b], 'MS-5C = MS-4B + PPC days; MS-6C = MS-5C + shipment days');
        $this->assertNull($v1->boa6c, 'no BOA-6C without a lot');

        DB::table('ppc_ms5c_reschedules')->insert(['wo_no' => self::WO, 'serial_no' => 'V-1', 'ms5c_date' => '2026-12-22', 'updated_at' => now()]);
        DB::table('rel_ms6c_reschedules')->insert(['unit' => 1, 'wo_no' => self::WO, 'serial_no' => 'V-2', 'ms6c_date' => '2027-01-05', 'created_at' => now(), 'updated_at' => now()]);
        $rows = $s->serials(1)->keyBy('serial_no');
        $this->assertSame(['2026-12-22', '2026-12-27'], [$rows['V-1']->ms5, $rows['V-1']->ms6c], 'rescheduled MS-5C moves MS-6C');
        $this->assertSame('2027-01-05', $rows['V-2']->ms6c);
    }

    public function test_shipment_lot_new_modify_and_view(): void
    {
        $s = app(ReleaseService::class);
        $this->assertSame(['SP-1', 'V-1', 'V-2'], $s->lotSerials(1, 'new', self::WO)->pluck('serial_no')->sort()->values()->all(), 'not on hold, cancelled or despatched');
        $this->refused('lot', fn () => $s->saveLot(1, self::WO, ['V-1'], '0', 'E0001', true));
        $this->refused('lot', fn () => $s->saveLot(1, self::WO, ['V-1'], '1.5', 'E0001', true));
        $this->refused('serials', fn () => $s->saveLot(1, self::WO, [], '1', 'E0001', true));
        $this->refused('serials', fn () => $s->saveLot(1, self::WO, ['V-3'], '1', 'E0001', true));
        $this->assertSame(2, $s->saveLot(1, self::WO, ['V-1', 'V-2'], '1', 'E0001', true));
        $this->refused('serials', fn () => $s->saveLot(1, self::WO, ['V-1'], '2', 'E0001', true));

        $view = $s->lotSerials(1, 'lot', self::WO)->keyBy('serial_no');
        $this->assertSame(7, $view['V-1']->boa6c);
        $this->assertSame('2026-12-20', $view['V-1']->expected, 'latest MS-5C in the lot (V-2, 13-12) + 7 days');
        $this->assertSame('2026-12-20', $view['V-2']->expected);

        $s->saveLot(1, self::WO, ['V-2'], '2', 'E0001', false);
        $this->assertSame('2026-12-18', $s->lotSerials(1, 'lot', self::WO)->keyBy('serial_no')['V-1']->expected, 'V-1 alone in lot 1 now');
        $this->refused('serials', fn () => $s->saveLot(1, self::WO, ['SP-1'], '3', 'E0001', false));

        Livewire::test(ShipmentLots::class)->set('wo', self::WO)->call('search')->set('selected', ['SP-1'])->set('lot', '3')->call('save')->assertHasNoErrors()->assertSee('Lot 3 saved');
        $this->assertSame(3, (int) DB::table('rel_shipment_lots')->where('serial_no', 'SP-1')->value('lot_no'));
        Livewire::test(ShipmentLots::class)->set('mode', 'view')->call('search')->assertSee('V-2')->call('export')->assertFileDownloaded();
        $this->loginAs($this->userWith('release.view'));
        Livewire::test(ShipmentLots::class)->assertSet('mode', 'view')->set('wo', self::WO)->call('save')->assertForbidden();
    }

    public function test_ms6c_rescheduling(): void
    {
        $s = app(ReleaseService::class);
        $this->assertSame(['V-1', 'V-2'], $s->ms6cSerials(1, 'new')->pluck('serial_no')->all(), 'finished, accepted, not despatched valves');
        $this->refused('date', fn () => $s->rescheduleMs6c(1, self::WO, 'V-1', '2026-12-19', 'E0001'));
        $this->refused('serial', fn () => $s->rescheduleMs6c(1, self::WO, 'NOPE', '2026-12-30', 'E0001'));
        $this->refused('date', fn () => $s->uploadMs6c(1, [[self::WO, 'V-1', '2026-12-30'], [self::WO, 'V-2', '2026-01-01']], 'E0001'));
        $this->assertSame(0, DB::table('rel_ms6c_reschedules')->count(), 'all or nothing');
        $this->assertSame(2, $s->uploadMs6c(1, [[self::WO, 'V-1', '2026-12-30'], [self::WO, 'V-2', 46387]], 'E0001'), 'Excel date number');
        $this->assertSame('2026-12-31', DB::table('rel_ms6c_reschedules')->where('serial_no', 'V-2')->value('ms6c_date'));
        $s->rescheduleMs6c(1, self::WO, 'V-1', '2027-01-04', 'E0001');
        $this->assertSame(1, DB::table('rel_ms6c_reschedules')->where('serial_no', 'V-1')->count(), 'updated, not inserted again');
        $this->assertSame([], $s->ms6cSerials(1, 'new')->pluck('serial_no')->all());

        Livewire::test(Ms6cRescheduling::class)->set('mode', 'modify')->call('pick', self::WO, 'V-1', '2027-01-04')->set('date', '2027-01-10')->call('save')->assertHasNoErrors();
        $this->assertSame('2027-01-10', DB::table('rel_ms6c_reschedules')->where('serial_no', 'V-1')->value('ms6c_date'));
        $this->loginAs($this->userWith('release.view'));
        Livewire::test(Ms6cRescheduling::class)->assertSet('mode', 'view')->assertSee('V-1')->call('save')->assertForbidden();
    }

    public function test_fg_to_ship_days_master(): void
    {
        $s = app(ReleaseService::class);
        $this->refused('code', fn () => $s->saveShipDays('D1', 1, 1, 'E0001'));
        $this->refused('fg_to_pack', fn () => $s->saveShipDays('VD', -1, 1, 'E0001'));
        $this->refused('pack_to_ship', fn () => $s->saveShipDays('VD', 1, 'x', 'E0001'));
        $s->saveShipDays('vd', 2, 6, 'E0001');
        $days = $s->shipDays()->keyBy('code');
        $this->assertSame([2, 6], [$days['VD']->fg_to_pack, $days['VD']->pack_to_ship]);
        $this->assertTrue($days->has('DE'));

        Livewire::test(ShipDays::class)->set('days.DE.fg_to_pack', '5')->call('save', 'DE')->assertHasNoErrors();
        $this->assertSame(5, (int) DB::table('rel_fg_ship_days')->where('wo_type_code', 'DE')->value('fg_to_pack'));
        Livewire::test(ShipDays::class)->set('newCode', 'ES')->call('add')->assertHasNoErrors();
        $this->assertTrue(DB::table('rel_fg_ship_days')->where('wo_type_code', 'ES')->exists());
    }

    public function test_import_and_reports(): void
    {
        $dir = storage_path('framework/testing/old-release');
        @mkdir($dir, 0777, true);
        file_put_contents("{$dir}/Despatches.csv", "invoiceno,itemno,invoicedate,shipmentdate,are1no,oano,woserialnum,qty,retqty\n"
            .'FCC2600001,1,2026-11-25,,,'.self::WO.",V-4,1,0\n"
            .'EXP2600002,1,2026-12-05,2026-12-08,ARE-9,'.self::WO.",V-1,1,0\n"
            .'EXP2600003,1,2026-12-06,,,'.self::WO.",V-2,1,0\n"
            .'SUP2600004,1,2026-12-06,,,'.self::WO.",V-2,1,0\n"
            .'FCC2600005,1,2026-12-10,,,'.self::WO.",SP-1,2,1\n");
        file_put_contents("{$dir}/SerialDespatch.csv", "WONum,SerialNum,despatchqty\n".self::WO.",V-1,1\n");
        file_put_contents("{$dir}/SHI_ShipmentLot.csv", "WoNum,SerialNum,LotNum,UpdatedBy,UpdatedDate\n".self::WO.",V-2,4,E0009,2026-12-01\n");
        $this->artisan('release:import-old', ['folder' => $dir])->assertSuccessful();
        $this->artisan('release:import-old', ['folder' => $dir])->assertSuccessful();
        $this->assertSame(5, DB::table('rel_despatches')->count(), 'nightly copy replaces, not adds');
        $this->assertSame(1.0, (float) DB::table('mrp_serials')->where('serial_no', 'V-1')->value('despatch_qty'));
        $this->assertSame(4, (int) DB::table('rel_shipment_lots')->where('serial_no', 'V-2')->value('lot_no'));

        $r = app(ReleaseReportService::class);
        $ships = $r->shipments(1);
        $this->assertEqualsCanonicalizing(['V-4', 'V-1', 'SP-1'], $ships->keys()->all(), 'EXP without ARE and SUP do not count');
        $this->assertSame('2026-12-08', $ships['V-1']->first()->on, 'EXP counts on the shipment date');
        $this->assertSame(1.0, $ships['SP-1']->first()->qty, 'net of returns');

        $ms6c = $r->run('ms6c', 1, [])->keyBy('Serial number');
        $this->assertFalse($ms6c->has('SP-1'), 'valves only');
        $this->assertFalse($ms6c->has('V-5'), 'not cancelled');
        $this->assertSame(1.0, $ms6c['V-1']['MS-6C quantity'], 'shipped in this month still counts');
        $this->assertSame(1.0, $ms6c['V-1']['Shipped from the 1st of this month']);
        $this->assertSame(0.0, $ms6c['V-4']['MS-6C quantity'], 'shipped before the 1st of this month');
        $this->assertSame(0, $ms6c['V-4']['MS-6C week']);
        $this->assertSame(51, $ms6c['V-1']['MS-6C week'], '16-12-2026 is in SQL Server week 51');
        $weeks = $r->run('ms6c_weeks', 1, [])->keyBy('MS-5C week');
        $this->assertSame(2.0, $weeks['2026-W50']['MS-6C 2026-W51'], 'V-1 and V-3 (MS-5C 11-12 and 12-12)');

        $schedule = $r->run('schedule', 1, ['from' => '2026-12-01', 'to' => '2026-12-31'])->keyBy('Serial number');
        $this->assertFalse($schedule->has('V-1'), 'fully despatched');
        $this->assertFalse($schedule->has('V-5'), 'cancelled');
        $this->assertSame('Engineering hold', $schedule['V-3']['Hold status']);
        $this->assertSame('m. Pending shipment', $schedule['SP-1']['Assembly status']);
        $this->assertSame('VS', $schedule['V-2']['V/S']);

        $otd = $r->run('otd', 1, ['from' => '2026-11-01', 'to' => '2026-12-31'])->keyBy('Invoice number');
        $this->assertSame('Yes', $otd['FCC2600001']['On time'], 'invoiced 25-11, MS-6B 28-12');
        $this->assertCount(5, $otd);
        $this->refused('to', fn () => $r->run('otd', 1, ['from' => '2025-01-01', 'to' => '2026-12-31']));

        $this->get(route('release.reports'))->assertOk();
        Livewire::test(ReleaseReports::class)->set('report', 'otd')->set('from', '2026-11-01')->call('show')->assertSee('FCC2600001')->call('export')->assertFileDownloaded();
        $this->loginAs($this->userWith('assembly.view'));
        $this->get(route('release.shipment-lot'))->assertForbidden();
    }
}

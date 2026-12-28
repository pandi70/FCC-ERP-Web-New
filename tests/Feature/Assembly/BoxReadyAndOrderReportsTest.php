<?php

namespace Tests\Feature\Assembly;

use App\Models\User;
use App\Support\UnitContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Assembly\Livewire\PackingBoxReady;
use Modules\Assembly\Livewire\Reports;
use Modules\Assembly\Services\FloorService;
use Modules\Assembly\Services\ReportService;
use Tests\TestCase;

/** Plan step 2c: packing box ready, Assembly order status, return note reasons and return note lines reports. */
class BoxReadyAndOrderReportsTest extends TestCase
{
    use RefreshDatabase;

    private const WO = '260080DE';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->user = $this->userWith(...array_keys(config('fcc_permissions.assembly')));
        $this->user->forceFill(['empcode' => 'E0001'])->save();
        $this->loginAs($this->user);
        app(UnitContext::class)->set(1);
        foreach ([['V-1', false], ['V-2', false], ['SP-1', true]] as $i => [$serial, $spare]) {
            DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => self::WO, 'serial_no' => $serial, 'tag_no' => "FV-{$i}", 'spare' => $spare, 'qty' => 1, 'issued_qty' => 1, 'status' => 2,
                'created_at' => now(), 'updated_at' => now()]);
        }
        $orders = [ // iss_no, serial, type, system, ord, acc, store, status
            ['ISS2600021', 'V-1', 0, true, 1, 1, 0, 1], ['ISS2600022', 'V-2', 0, true, 1, 0, 0, 2],
            ['ISS2600023', 'V-1', 3, false, 2, 2, 2, 1], ['ISS2600024', null, 0, false, 0, 0, 0, 0],
        ];
        foreach ($orders as [$no, $serial, $type, $system, $ord, $acc, $store, $status]) {
            DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => $no, 'order_no' => self::WO, 'serial_no' => $serial, 'iss_date' => '2026-12-02', 'iss_type' => $type, 'system_generated' => $system,
                'part_number' => $type === 3 ? '1063-ACT' : null, 'ord_qty' => $ord, 'acc_qty' => $acc, 'store_recd_qty' => $store, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('asm_aans')->insert([
            ['unit' => 1, 'aan_no' => 'AAN2600031', 'aan_date' => '2026-12-05', 'iss_no' => 'ISS2600021', 'wo_no' => self::WO, 'serial_no' => 'V-1', 'qty_recd' => 1, 'final_on' => '2026-12-09', 'final_by_code' => 'E0001', 'store_on' => null, 'cert_pack' => true],
            ['unit' => 1, 'aan_no' => 'AAN2600032', 'aan_date' => '2026-12-06', 'iss_no' => 'ISS2600023', 'wo_no' => self::WO, 'serial_no' => 'V-1', 'qty_recd' => 2, 'final_on' => '2026-12-07', 'final_by_code' => 'E0001', 'store_on' => '2026-12-08', 'cert_pack' => false],
        ]);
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

    public function test_packing_box_ready_new_modify_and_untick(): void
    {
        $floor = app(FloorService::class);
        $this->assertSame(['V-1', 'V-2'], $floor->boxSerials(1, self::WO, 'new')->pluck('serial_no')->all(), 'valves only');
        $this->refused('ready_by', fn () => $floor->saveBox(1, 'V-1', true, '', '2026-12-10', $this->user, true));
        $this->refused('ready', fn () => $floor->saveBox(1, 'V-1', false, 'E0001', '2026-12-10', $this->user, true));
        $this->refused('serial', fn () => $floor->saveBox(1, 'SP-1', true, 'E0001', '2026-12-10', $this->user, true));
        $floor->saveBox(1, 'V-1', true, 'E0001', '2026-12-10', $this->user, true);
        $this->refused('serial', fn () => $floor->saveBox(1, 'V-1', true, 'E0001', '2026-12-10', $this->user, true));
        $this->assertSame(['V-2'], $floor->boxSerials(1, self::WO, 'new')->pluck('serial_no')->all());

        $floor->saveBox(1, 'V-1', true, 'E0001', '2026-12-12', $this->user, false);
        $this->assertSame('2026-12-12', DB::table('asm_packing_box_ready')->where('serial_no', 'V-1')->value('ready_on'));
        $floor->saveBox(1, 'V-1', false, null, null, $this->user, false);
        $this->assertFalse(DB::table('asm_packing_box_ready')->where('serial_no', 'V-1')->exists(), 'unticked on modify: mark taken off');

        Livewire::test(PackingBoxReady::class)->call('openWo', self::WO)->call('pick', 'V-2')->set('readyBy', 'E0001')->call('save')->assertHasNoErrors();
        Livewire::test(PackingBoxReady::class)->set('mode', 'view')->call('openWo', self::WO)->assertSee('V-2');
        $this->loginAs($this->userWith('assembly.view'));
        Livewire::test(PackingBoxReady::class)->call('openWo', self::WO)->call('pick', 'V-1')->set('readyBy', 'E0001')->call('save')->assertForbidden();
    }

    public function test_assembly_order_status_pending_and_completed(): void
    {
        $r = app(ReportService::class);
        $pending = $r->orderStatus(1, '2026-12-01', '2026-12-31', false);
        $this->assertEqualsCanonicalizing(['ISS2600022', 'ISS2600024'], $pending->pluck('Assembly order')->unique()->values()->all());
        $this->assertSame('Miscellaneous', $pending->firstWhere('Assembly order', 'ISS2600024')['Order type']);
        $this->assertSame('Partially issued', $pending->firstWhere('Assembly order', 'ISS2600022')['Issued status']);

        $done = $r->orderStatus(1, '2026-12-01', '2026-12-31', true)->keyBy('Assembly order');
        $this->assertSame(['ISS2600021', 'ISS2600023'], $done->keys()->sort()->values()->all());
        $this->assertSame('2026-12-09', $done['ISS2600021']['Completed'], 'valve: last final inspection');
        $this->assertSame('Y', $done['ISS2600021']['Certification pack']);
        $this->assertSame('2026-12-08', $done['ISS2600023']['Completed'], 'sub assembly: stores receipt');
        $this->assertSame('Sub assembly', $done['ISS2600023']['Order type']);
        $this->assertSame('1063-ACT', $done['ISS2600023']['Tag / part number']);
        $this->assertCount(0, $r->orderStatus(1, '2026-12-10', '2026-12-31', true), 'completed before the period');
    }

    public function test_return_note_reports(): void
    {
        $issue = DB::table('str_issues')->insertGetId(['unit' => 1, 'issue_no' => 'IS2600001', 'iss_no' => 'ISS2600022', 'serial_no' => 'V-2', 'issue_date' => '2026-12-03', 'created_at' => now(), 'updated_at' => now()]);
        $line = DB::table('str_issue_lines')->insertGetId(['issue_id' => $issue, 'sno' => 3, 'part_number' => 'P-9', 'qty' => 2, 'unit_value' => 150]);
        foreach ([['RN2600001', '2026-12-04', true, '2026-12-06', 'Wrong part'], ['RN2600002', '2026-12-11', false, null, 'Damaged']] as [$no, $on, $acc, $accOn, $why]) {
            $id = DB::table('str_return_notes')->insertGetId(['unit' => 1, 'ret_no' => $no, 'ret_date' => $on, 'issue_id' => $issue, 'issue_no' => 'IS2600001', 'iss_no' => 'ISS2600022', 'serial_no' => 'V-2', 'reason' => $why, 'raised_by_code' => 'E0001',
                'accepted' => $acc, 'accepted_on' => $accOn, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('str_return_note_lines')->insert(['return_note_id' => $id, 'issue_line_id' => $line, 'part_number' => 'P-9', 'qty' => 2]);
        }
        $r = app(ReportService::class);
        $this->assertSame(['RN2600002', 'RN2600001'], $r->returnReasons(1, '2026-12-01', '2026-12-31', 'all')->pluck('Return number')->all());
        $this->assertSame(['RN2600001'], $r->returnReasons(1, '2026-12-01', '2026-12-31', 'received')->pluck('Return number')->all());
        $this->assertSame(['RN2600002'], $r->returnReasons(1, '2026-12-01', '2026-12-31', 'pending')->pluck('Return number')->all());

        $lines = $r->returnLines(1, '2026-12-01', '2026-12-31', false)->keyBy('Return note');
        $this->assertSame(300.0, $lines['RN2600001']['Value']);
        $this->assertSame(0.0, $lines['RN2600002']['Stores received quantity']);
        $this->assertSame(['RN2600001'], $r->returnLines(1, '2026-12-05', '2026-12-31', true)->pluck('Return note')->all(), 'by stores date');

        Livewire::test(Reports::class)->set('report', 'return_reasons')->assertSet('option', 'all')->set('from', '2026-12-01')->call('show')->assertSee('Wrong part')
            ->set('report', 'orders')->assertSet('option', 'pending')->set('from', '2026-12-01')->call('show')->assertSee('ISS2600024');
    }
}

<?php

namespace Tests\Feature\Assembly;

use App\Models\User;
use App\Support\UnitContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Assembly\Livewire\Aans;
use Modules\Assembly\Livewire\TpiSchedule;
use Modules\Assembly\Services\AanService;
use Modules\Assembly\Services\TpiService;
use Tests\TestCase;

class AanTest extends TestCase
{
    use RefreshDatabase;

    private const WO = '260050DE';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->user = $this->userWith(...array_keys(config('fcc_permissions.assembly')));
        $this->loginAs($this->user);
        app(UnitContext::class)->set(1);
        DB::table('str_settings')->insert(['unit' => 1, 'open_month' => '2026-12-01']);
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => self::WO, 'serial_no' => 'S-1', 'tag_no' => 'FV-1', 'qty' => 2, 'issued_qty' => 2, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customers')->insert(['id' => 1, 'code' => '0001', 'company_name' => 'Alpha Refineries', 'created_at' => now(), 'updated_at' => now()]);
        $wo = DB::table('work_orders')->insertGetId(['unit' => 1, 'wo_no' => self::WO, 'wo_type_id' => 1, 'wo_date' => '2026-11-01', 'issue_date' => '2026-11-01', 'customer_id' => 1,
            'loi_no' => 'L', 'customer_po_no' => 'P', 'customer_po_date' => '2026-11-01', 'po_receipt_date' => '2026-11-01', 'currency_id' => 1, 'exchange_factor' => 1,
            'valve_qty' => 2, 'spare_qty' => 0, 'total_value' => 1, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('work_order_lines')->insert(['work_order_id' => $wo, 'item_no' => 1, 'serial_no' => 'S-1', 'kind' => 'valve', 'description' => 'Globe valve', 'quantity' => 2, 'unit_price' => 100000, 'created_at' => now(), 'updated_at' => now()]);
        // A valve order for 2, kit fully issued, and a sub-assembly order (type 3) for 1 that goes into stock.
        $this->order('ISS2600001', 'S-1', 2, true, 0, null, [[10, 10], [4, 4]]);
        $this->order('ISS2600002', null, 1, false, 3, 'SA-100', [[3, 3]]);
    }

    private function order(string $no, ?string $serial, float $qty, bool $system, int $type, ?string $part, array $lines): void
    {
        DB::table('str_issue_orders')->insert(['unit' => 1, 'iss_no' => $no, 'order_no' => self::WO, 'serial_no' => $serial, 'iss_date' => '2026-12-01', 'iss_type' => $type, 'system_generated' => $system,
            'part_number' => $part, 'ord_qty' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($lines as $i => [$required, $issued]) {
            DB::table('str_issue_order_lines')->insert(['iss_no' => $no, 'sno' => $i + 1, 'part_number' => "P-{$no}-{$i}", 'qty_required' => $required, 'qty_issued' => $issued]);
        }
    }

    private function aans(): AanService
    {
        return app(AanService::class);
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

    private function orderRow(string $no): object
    {
        return DB::table('str_issue_orders')->where('iss_no', $no)->first();
    }

    public function test_air_is_limited_to_the_issued_quantity_and_numbered_per_year(): void
    {
        $order = $this->orderRow('ISS2600001');
        $this->assertSame(2.0, $this->aans()->pending($order));
        DB::table('str_issue_order_lines')->where('iss_no', 'ISS2600001')->where('sno', 2)->update(['qty_issued' => 2]);
        $this->assertSame(1.0, $this->aans()->pending($this->orderRow('ISS2600001')), 'half the second part issued: one assembly');

        $this->refused('qty', fn () => $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 2], $this->user));
        $aan = $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1, 'assembled_by_code' => $this->user->empcode], $this->user);
        $this->assertSame('AAN2600001', $aan->aan_no);
        $this->assertSame(1.0, (float) $this->orderRow('ISS2600001')->comp_qty);
        $this->assertSame(0.0, $this->aans()->pending($this->orderRow('ISS2600001')));
        $this->refused('assembled_by_code', fn () => $this->aans()->raiseAir(1, 'ISS2600002', ['qty' => 1, 'assembled_by_code' => 'NOBODY'], $this->user));
    }

    public function test_air_refusals_return_note_tba_spec_amendment_and_actuator_serial(): void
    {
        DB::table('str_return_notes')->insert(['unit' => 1, 'ret_no' => 'RET260001', 'ret_date' => '2026-12-05', 'iss_no' => 'ISS2600001', 'accepted' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->refused('iss_no', fn () => $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1], $this->user));
        DB::table('str_return_notes')->update(['accepted' => true]);

        DB::table('work_order_lines')->update(['unit_price' => 0]);
        $this->refused('qty', fn () => $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1], $this->user));
        DB::table('work_order_lines')->update(['unit_price' => 5000]);

        DB::table('bom_spec_amendments')->insert(['unit' => 1, 'amendment_no' => 'SA-1', 'amendment_date' => '2026-12-01', 'serial_no' => 'S-1', 'created_at' => now(), 'updated_at' => now()]);
        $this->refused('spec_ack', fn () => $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1], $this->user));
        $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1, 'spec_ack' => true, 'act_serial_no' => 'ACT-9'], $this->user);
        $this->refused('act_serial_no', fn () => $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1, 'spec_ack' => true, 'act_serial_no' => 'ACT-9'], $this->user));
    }

    public function test_quality_initial_then_final_after_tpi_sets_the_serial_quantity_and_status(): void
    {
        $aan = $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 2], $this->user)->aan_no;
        $this->refused('acc', fn () => $this->aans()->initial($aan, ['acc' => 1, 'ret' => 0], $this->user));
        $this->refused('date', fn () => $this->aans()->initial($aan, ['acc' => 2, 'ret' => 0, 'date' => '2026-12-01'], $this->user));
        $this->refused('acc', fn () => $this->aans()->final($aan, ['acc' => 2, 'ret' => 0, 'cert_pack' => 'yes'], $this->user));
        $this->aans()->initial($aan, ['acc' => 2, 'ret' => 0, 'checks' => ['qc' => true]], $this->user);

        // TPI scheduled and still open: the final inspection waits.
        app(TpiService::class)->saveOrder(1, self::WO, true, 'Agency', null, $this->user);
        app(TpiService::class)->saveSerial(1, self::WO, 'S-1', ['status' => 'Scheduled', 'stages' => ['hydro' => ['planned' => '2026-12-09']]], $this->user);
        $this->refused('acc', fn () => $this->aans()->final($aan, ['acc' => 2, 'ret' => 0, 'cert_pack' => 'yes'], $this->user));
        $this->refused('status', fn () => app(TpiService::class)->saveSerial(1, self::WO, 'S-1', ['status' => 'Completed', 'stages' => ['hydro' => ['planned' => '2026-12-09']]], $this->user));
        app(TpiService::class)->saveSerial(1, self::WO, 'S-1', ['status' => 'Completed', 'stages' => ['hydro' => ['planned' => '2026-12-09', 'done' => '2026-12-10']]], $this->user);

        $this->refused('acc', fn () => $this->aans()->final($aan, ['acc' => 1, 'ret' => 0, 'cert_pack' => 'yes'], $this->user));
        $this->refused('cert_pack', fn () => $this->aans()->final($aan, ['acc' => 1, 'ret' => 1], $this->user));
        $this->aans()->final($aan, ['acc' => 1, 'ret' => 1, 'cert_pack' => 'yes', 'traceability' => 'HT-77'], $this->user);

        $order = $this->orderRow('ISS2600001');
        $this->assertSame([2.0, 1.0, 1.0], [(float) $order->comp_qty, (float) $order->acc_qty, (float) $order->ret_qty]);
        $serial = DB::table('mrp_serials')->where('serial_no', 'S-1')->first();
        $this->assertSame([1.0, 5], [(float) $serial->fg_qty, (int) $serial->status]);
        $this->assertSame(1, (int) DB::table('asm_aans')->where('aan_no', $aan)->value('cert_pack'));

        // The returned one comes back for a new AIR; once accepted the serial is complete.
        $this->assertSame(1.0, $this->aans()->pending($order));
        $second = $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1], $this->user)->aan_no;
        $this->aans()->initial($second, ['acc' => 1, 'ret' => 0], $this->user);
        $this->aans()->final($second, ['acc' => 1, 'ret' => 0, 'cert_pack' => 'no'], $this->user);
        $serial = DB::table('mrp_serials')->where('serial_no', 'S-1')->first();
        $this->assertSame([2.0, 10], [(float) $serial->fg_qty, (int) $serial->status]);
        $this->refused('qty', fn () => $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1], $this->user));
    }

    public function test_tpi_not_applicable_lets_the_final_inspection_through(): void
    {
        $aan = $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1], $this->user)->aan_no;
        $this->aans()->initial($aan, ['acc' => 1, 'ret' => 0], $this->user);
        app(TpiService::class)->saveOrder(1, self::WO, true, null, null, $this->user);
        app(TpiService::class)->saveSerial(1, self::WO, 'S-1', ['status' => 'Failed', 'fail_reason' => 'Seat leak'], $this->user);
        $this->assertFalse($this->aans()->tpiCleared('S-1'));
        app(TpiService::class)->saveOrder(1, self::WO, false, null, null, $this->user);
        $this->assertTrue($this->aans()->tpiCleared('S-1'));
        $this->refused('fail_reason', fn () => app(TpiService::class)->saveSerial(1, self::WO, 'S-1', ['status' => 'Failed'], $this->user));
    }

    public function test_stores_receipt_puts_sub_assemblies_into_stock_and_not_valves(): void
    {
        $sub = $this->aans()->raiseAir(1, 'ISS2600002', ['qty' => 1], $this->user)->aan_no;
        $this->refused('qty', fn () => $this->aans()->receive($sub, ['qty' => 1], $this->user));
        $this->aans()->initial($sub, ['acc' => 1, 'ret' => 0], $this->user);
        $this->aans()->final($sub, ['acc' => 1, 'ret' => 0], $this->user);
        $this->refused('qty', fn () => $this->aans()->receive($sub, ['qty' => 2], $this->user));
        $this->aans()->receive($sub, ['qty' => 1, 'date' => '2026-12-10'], $this->user);
        $this->assertSame(1.0, (float) DB::table('str_stock')->where('part_number', 'SA-100')->value('on_hand'));
        $this->assertSame(1.0, (float) $this->orderRow('ISS2600002')->store_recd_qty);
        $this->refused('qty', fn () => $this->aans()->receive($sub, ['qty' => 1], $this->user));

        $valve = $this->aans()->raiseAir(1, 'ISS2600001', ['qty' => 1], $this->user)->aan_no;
        $this->aans()->initial($valve, ['acc' => 1, 'ret' => 0], $this->user);
        $this->aans()->final($valve, ['acc' => 1, 'ret' => 0, 'cert_pack' => 'no'], $this->user);
        $this->aans()->receive($valve, ['qty' => 1], $this->user);
        $this->assertSame(1, DB::table('str_stock_movements')->count(), 'only the sub-assembly moved stock');
    }

    public function test_screens_render_and_raise_through_livewire(): void
    {
        foreach (['assembly.air', 'assembly.aan-quality', 'assembly.aan-stores', 'assembly.tpi'] as $route) {
            $this->get(route($route))->assertOk();
        }
        Livewire::test(Aans::class, ['mode' => 'air'])->assertSee('ISS2600001')
            ->call('pickOrder', 'ISS2600001')->set('form.qty', '1')->call('saveAir')->assertHasNoErrors()->assertSee('AAN2600001');
        Livewire::test(Aans::class, ['mode' => 'quality'])->assertSee('AAN2600001')
            ->call('pickAan', 'AAN2600001')->set('form.acc', '1')->set('form.ret', '0')->call('saveInspection')->assertHasNoErrors();
        $this->assertNotNull(DB::table('asm_aans')->value('init_on'));
        Livewire::test(TpiSchedule::class)->call('open', self::WO)->assertSee('S-1')->call('saveOrder')->assertSee('TPI details saved');
    }

    public function test_view_only_user_cannot_raise(): void
    {
        $this->loginAs($this->userWith('assembly.view'));
        Livewire::test(Aans::class, ['mode' => 'air'])->call('pickOrder', 'ISS2600001')->set('form.qty', '1')->call('saveAir')->assertForbidden();
        Livewire::test(Aans::class, ['mode' => 'stores'])->call('receive')->assertForbidden();
    }
}

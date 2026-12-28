<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Assembly\Services\AanService;
use Modules\Assembly\Services\CertificateService;
use Modules\Assembly\Services\FloorService;
use Modules\Assembly\Services\TpiService;
use Modules\Bom\Services\AssemblyBomService;
use Modules\MachineShop\Services\ShopOrderService;
use Modules\MachineShop\Services\SrnService;
use Modules\Mrp\Services\MrpRunner;
use Modules\Planning\Services\ManufacturingScheduleService;
use Modules\Ppc\Services\AssemblyOrderService;
use Modules\Ppc\Services\PpcService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Models\SupplierPrice;
use Modules\Purchase\Services\PurchaseOrderService;
use Modules\Quality\Services\InspectionService;
use Modules\Quality\Services\LineRejectionService;
use Modules\Release\Services\ReleaseService;
use Modules\Sales\Models\WorkOrder;
use Modules\Stores\Services\DcService;
use Modules\Stores\Services\GrnService;
use Modules\Stores\Services\IssueService;
use Modules\Stores\Services\StockDocService;
use RuntimeException;

/**
 * DEMO DATA, start to end: takes the approved demo work order of DemoSalesSeeder (3 valves + 1 spare) through
 * Planning, BOM, MRP, Purchase, Stores, Quality, Machine Shop, PPC, Assembly and Product Release, so every
 * screen has something to show. Uses the parts of DemoBomSeeder.
 *
 * Only for the separate demo database (fcc_erp_demo); never for the database holding real data. See DemoAllSeeder.
 */
class DemoFlowSeeder extends Seeder
{
    private User $by;

    private WorkOrder $wo;

    /** @var list<string> valve serials of the demo work order */
    private array $valves = [];

    private string $spare = '';

    /** @var array<string, string> issue order number by serial */
    private array $iss = [];

    /** @var array<string, PurchaseOrder> by supplier code */
    private array $pos = [];

    public function run(): void
    {
        if (app()->isProduction() || DB::getDatabaseName() !== 'fcc_erp_demo') {
            throw new RuntimeException('Demo flow data is only loaded into the fcc_erp_demo database.');
        }
        $this->by = User::query()->where('username', 'admin')->firstOrFail();
        auth()->login($this->by);
        $this->wo = WorkOrder::query()->where('project', 'DEMO Crude unit revamp')->with('lines')->firstOrFail();
        $this->valves = $this->wo->lines->where('kind', 'valve')->pluck('serial_no')->values()->all();
        $this->spare = (string) $this->wo->lines->firstWhere('kind', 'spare')?->serial_no;
        DB::table('str_settings')->updateOrInsert(['unit' => 1], ['open_month' => now()->startOfMonth()->toDateString()]);

        $this->planning();
        $this->boms();
        $this->mrp();
        $this->purchase();
        $this->receive();
        $this->machineShop();
        $this->issues();
        $this->assembly();
        $this->ppc();
        $this->release();
        $this->sideDocuments();
    }

    /** Manufacturing schedule of the work order, released. */
    private function planning(): void
    {
        $plans = app(ManufacturingScheduleService::class);
        $schedule = $plans->start($this->wo, $this->by);
        $d = fn (int $days) => now()->addDays($days)->toDateString();
        $rows = [];
        foreach ($this->wo->lines as $line) {
            $rows[$line->id] = ['po_receipt_date' => $d(-21), 'days' => 140, 'ms1_date' => $d(-14), 'ms2_date' => $d(-7), 'ms3_date' => $d(7), 'ms4a_date' => $d(21),
                'ms4b_date' => $d(28), 'kit_lot' => 1, 'ms4bm_date' => $d(28), 'ms4c_date' => $d(30), 'ms5b_date' => $d(35), 'ms5c_date' => $d(36),
                'ms6b_date' => $d(42), 'shipment_lot' => 1, 'ms6bm_date' => $d(42), 'ms6c_date' => $d(45), 'exworks_date' => $d(42), 'cdd' => $d(56), 'total_lead_weeks' => 20];
        }
        $schedule = $plans->saveDraft($schedule, $rows, 'DEMO schedule', $this->by);
        $plans->release($plans->submit($schedule, $this->by), $this->by);
    }

    /** A live BOM for each valve and the spare, so MRP plans them. */
    private function boms(): void
    {
        $boms = app(AssemblyBomService::class);
        foreach ($this->valves as $serial) {
            $no = $boms->create(1, $serial, $this->by)->bom_no;
            foreach ([['DEMO-BODY', 1, 'A'], ['DEMO-BONNET', 1, 'A'], ['DEMO-PLUG', 1, 'B'], ['DEMO-SEAT', 1, 'B'], ['DEMO-KIT', 1, 'B'], ['DEMO-ACTUATOR', 1, 'C'], ['DEMO-POSITIONER', 1, 'D']] as [$part, $qty, $section]) {
                $boms->addLine($no, $part, $qty, $section);
            }
            $boms->issueForChecking($no, $this->by);
            $boms->release($no, $this->by);
            $boms->releaseForIndent($no, now()->addDays(28)->toDateString(), now()->addDays(42)->toDateString(), $this->by);
        }
        if ($this->spare !== '') {
            // the spare's MRP serial names the part it makes (the old ERP's MRP serial does the same)
            DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => $this->wo->wo_no, 'serial_no' => $this->spare, 'tag_no' => 'DEMO-PLUG', 'qty' => 2, 'spare' => true,
                'status' => 0, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured', 'created_at' => now(), 'updated_at' => now()]);
            $no = $boms->createSpare(1, $this->spare, $this->by)->bom_no;
            $boms->releaseForIndent($no, now()->addDays(21)->toDateString(), now()->addDays(42)->toDateString(), $this->by);
        }
    }

    private function mrp(): void
    {
        app(MrpRunner::class)->run(1, 'DEMO');
    }

    /** Three suppliers with prices; a PO each from the MRP indents. Two approved and sent, one waiting for approval. */
    private function purchase(): void
    {
        DB::table('lookup_values')->where('list', 'currency')->where('legacy_id', 1)->update(['meta' => json_encode(['code' => 'INR', 'sales_rate' => '1'])]);
        DB::table('lookup_values')->updateOrInsert(['list' => 'payment_terms', 'legacy_id' => 3], ['name' => '45 days from receipt', 'sort_order' => 3]);
        $suppliers = [
            'D901' => ['DEMO Alpha Castings', 'Ambattur', [['DEMO-CASTING', 6, 4200], ['DEMO-BONNET', 6, 2600], ['DEMO-SEAT', 6, 900], ['DEMO-BAR', 1200, 1.8]]],
            'D902' => ['DEMO Beta Controls', 'Coimbatore', [['DEMO-ACTUATOR', 6, 38000], ['DEMO-POSITIONER', 6, 21000]]],
            'D903' => ['DEMO Gamma Seals', 'Pune', [['DEMO-GASKET', 12, 450], ['DEMO-PACKING', 6, 700]]],
        ];
        $service = app(PurchaseOrderService::class);
        foreach ($suppliers as $code => [$name, $city, $parts]) {
            $supplier = new Supplier(['name' => $name, 'address' => 'Industrial Estate', 'city' => $city, 'state' => 'Tamil Nadu', 'is_approved' => true, 'payment_terms_id' => 3,
                'cgst' => 9, 'sgst' => 9, 'gst_no' => '33AAAAD'.substr($code, 1).'1Z5', 'phone' => '044-2600'.substr($code, 1), 'email' => strtolower(str_replace(' ', '.', $name)).'@example.com']);
            $supplier->forceFill(['code' => $code])->save();
            foreach ($parts as [$part, , $price]) {
                SupplierPrice::create(['supplier_id' => $supplier->id, 'part_number' => $part, 'unit_price' => $price, 'currency_id' => 1, 'lead_time_days' => 21]);
            }
            $po = $service->place(['po_date' => now()->subDays(12)->toDateString(), 'po_type' => 0, 'po_for' => 'components', 'supplier_id' => $supplier->id, 'quote_ref' => "DEMO-Q-{$code}",
                'currency_id' => 1, 'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'ship_company' => 'Flow Control Commune', 'ship_address1' => 'F-96', 'ship_address2' => 'SIPCOT',
                'ship_city' => 'Chennai', 'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India', 'notes' => 'DEMO purchase order'],
                array_map(fn ($p) => ['part_number' => $p[0], 'qty' => $p[1], 'unit_value' => $p[2], 'due_date' => now()->addDays(10)->toDateString()], $parts), ['moq' => true, 'price' => true, 'lead' => true], $this->by, 1);
            if ($code !== 'D903') {
                $po = $service->send($service->approve($po, $this->by), $this->by);
            }
            $this->pos[$code] = $po;
        }
        // the seals arrive on an approved PO too; the second one stays with the approver
        $this->pos['D903'] = $service->approve($this->pos['D903'], $this->by);
        $service->place(['po_date' => now()->subDays(2)->toDateString(), 'po_type' => 0, 'po_for' => 'components', 'supplier_id' => Supplier::query()->where('code', 'D903')->value('id'),
            'quote_ref' => 'DEMO-Q-D903B', 'currency_id' => 1, 'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'ship_company' => 'Flow Control Commune', 'ship_address1' => 'F-96',
            'ship_address2' => 'SIPCOT', 'ship_city' => 'Chennai', 'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India', 'notes' => 'DEMO: waiting for approval'],
            [['part_number' => 'DEMO-GASKET', 'qty' => 24, 'unit_value' => 450, 'due_date' => now()->addDays(20)->toDateString()]], ['moq' => true, 'price' => true, 'lead' => true], $this->by, 1);
    }

    /** GRNs against the POs, then Quality: most accepted, one line partly rejected, one GRN left waiting for Quality. */
    private function receive(): void
    {
        foreach ([10 => 'Quarantine', 1 => 'Quarantine Accepted', 2 => 'Reject', 3 => 'Rework'] as $id => $name) {
            DB::table('qc_status_options')->insertOrIgnore(['id' => $id, 'name' => $name, 'for_grn' => true]);
        }
        $grns = app(GrnService::class);
        $qa = app(InspectionService::class);
        $day = fn (int $ago) => now()->subDays($ago)->toDateString();
        $n = 0;
        // the seals come in two deliveries: the first is inspected, the second waits for Quality
        $deliveries = [['D901', 1], ['D902', 1], ['D903', 2 / 3], ['D903', null]];
        foreach ($deliveries as [$code, $share]) {
            $po = $this->pos[$code]->fresh('lines', 'supplier');
            $lines = $po->lines->map(fn ($l) => ['line_no' => $l->line_no, 'qty' => $share === null ? (float) $l->qty - (float) $l->received_qty : round((float) $l->qty * $share),
                'batch_no' => 'H-'.$l->line_no.$code, 'weight' => '', 'hs_code' => ''])->keyBy('line_no')->all();
            $grn = $grns->receive($po, ['grn_date' => $day(8 - $n), 'invoice_no' => "DEMO-INV-{$code}-".($n + 1), 'invoice_date' => $day(9 - $n), 'gate_no' => 'G'.(101 + $n), 'gate_date' => $day(8 - $n),
                'transporter_id' => '', 'lr_no' => '', 'stores_remarks' => 'DEMO receipt'], $lines, $this->by);
            $n++;
            if ($share === null) {
                continue;
            }
            $quantities = [];
            $entries = [];
            foreach ($grn->lines as $l) {
                $rejected = $l->part_number === 'DEMO-SEAT' ? 1 : 0;
                $quantities[$l->line_no] = ['qty_accepted' => (float) $l->qty_received - $rejected, 'qty_rejected' => $rejected];
                if ($rejected > 0) {
                    $entries[] = ['line_no' => $l->line_no, 'option_id' => 2, 'qty' => $rejected, 'batch_no' => '', 'issues' => []];
                }
            }
            $qa->save($grn->fresh(['lines', 'order']), ['qa_date' => $day(7 - $n), 'qa_remarks' => 'DEMO inspection'], $quantities, $entries, $this->by);
        }
    }

    /** Shop orders: valve bodies from the castings and plugs from the bar, routed, logged, through Quality into stock; one order left in progress. */
    private function machineShop(): void
    {
        DB::table('ms_machines')->insertOrIgnore([['code' => 'M001', 'name' => 'DEMO CNC Lathe', 'hourly_cost' => 300], ['code' => 'M002', 'name' => 'DEMO VMC', 'hourly_cost' => 450]]);
        DB::table('ms_operations')->insertOrIgnore([['code' => 'O01', 'name' => 'Turning'], ['code' => 'O02', 'name' => 'Drilling'], ['code' => 'O03', 'name' => 'Facing']]);
        DB::table('ms_cancel_reasons')->insertOrIgnore(['id' => 1, 'reason' => 'RM Changes']);
        DB::table('ms_return_reasons')->insertOrIgnore(['id' => 1, 'reason' => 'Dimensional']);
        $shop = app(ShopOrderService::class);
        $srns = app(SrnService::class);
        $day = fn (int $ago) => now()->subDays($ago)->toDateString();
        $route = [['op_code' => 'O01', 'machine_code' => 'M001', 'run_time' => 30, 'set_time' => 20], ['op_code' => 'O02', 'machine_code' => 'M002', 'run_time' => 15, 'set_time' => 10]];
        foreach ([['DEMO-BODY', 'DEMO-CASTING', 3, 1, true], ['DEMO-PLUG', 'DEMO-BAR', 5, 120, true], ['DEMO-BODY', 'DEMO-CASTING', 3, 1, false]] as $i => [$part, $rm, $qty, $per, $finish]) {
            $o = $shop->create(1, ['order_date' => $day(5 - $i), 'req_date' => now()->addDays(7)->toDateString(), 'part_number' => $part, 'qty' => $qty, 'remarks' => 'DEMO shop order'],
                [['part_number' => $rm, 'qty' => $qty * $per]], $this->by);
            $shop->accept($o->id, now()->addDays(7)->toDateString(), false, $this->by);
            $line = DB::table('ms_order_materials')->where('order_id', $o->id)->value('id');
            $shop->issue($o->id, $day(5 - $i), [$line => ['qty' => $qty * $per, 'heat_no' => 'H-'.$rm]], $this->by);
            $shop->saveRouting($o->id, $route, $this->by);
            $shop->log(1, ['order_no' => $o->order_no, 'log_date' => $day(4 - $i), 'shift' => 'G', 'operator_code' => 'E0001', 'seq' => 1, 'op_qty' => $qty, 'acc_qty' => $qty], $this->by);
            if (! $finish) {
                continue; // still at drilling
            }
            $shop->log(1, ['order_no' => $o->order_no, 'log_date' => $day(3 - $i), 'shift' => '1', 'operator_code' => 'E0001', 'seq' => 2, 'op_qty' => $qty, 'acc_qty' => $qty], $this->by);
            $srn = $srns->raise(1, ['order_no' => $o->order_no, 'qty' => $qty], $this->by);
            $srns->quality($srn->id, ['qa_on' => $day(0), 'accepted_qty' => $qty], $this->by); // an SRN is raised today
            $srns->receive($srn->id, $day(0), $this->by);
        }
    }

    /** Assembly orders (issue orders) for the valves and the spare: kits requested and issued. */
    private function issues(): void
    {
        $issues = app(IssueService::class);
        foreach (array_merge($this->valves, [$this->spare]) as $serial) {
            $s = DB::table('mrp_serials')->where('serial_no', $serial)->first();
            $order = $issues->raiseOrder(1, $s->bom_no, ['qty' => (float) $s->qty, 'due_date' => now()->addDays(7)->toDateString(), 'remarks' => 'DEMO assembly order'], $this->by);
            if ($issues->needsKit($order)) {
                $issues->requestKit($order->iss_no, $this->by);
            }
            $lines = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->pluck('qty_required', 'id')->map(fn ($q) => (float) $q)->all();
            $issues->issue($order->iss_no, ['issue_date' => now()->toDateString(), 'issued_to_code' => 'E0001', 'remarks' => 'DEMO kit issue'], $lines, $this->by);
            $this->iss[$serial] = $order->iss_no;
        }
    }

    /**
     * The assembly floor, each valve at a different stage:
     *   1st - running card, WIP, AIR accepted by Quality (TPI done), certificate, packing box ready
     *   2nd - running card and WIP, AIR raised and waiting for Quality
     *   3rd - running card started (material traceability only)
     */
    private function assembly(): void
    {
        $floor = app(FloorService::class);
        $aans = app(AanService::class);
        $today = now()->toDateString();
        DB::table('lookup_values')->insertOrIgnore([['list' => 'valve_primer', 'legacy_id' => 1, 'name' => 'Zinc rich epoxy primer', 'sort_order' => 1, 'is_active' => true],
            ['list' => 'aan_delay_reason', 'legacy_id' => 1, 'name' => 'Waiting for TPI', 'sort_order' => 1, 'is_active' => true]]);

        foreach ($this->valves as $i => $serial) {
            $d = $this->cardValues($i, $i < 2 ? 'full' : 'material', 'G');
            $floor->saveCard(1, $serial, $d, $this->by);
            if ($i === 2) {
                continue;
            }
            $floor->saveWip(1, $serial, ['receipt' => true, 'receipt_by' => 'E0001', 'receipt_on' => $today, 'valve_paint_by' => 'E0001', 'valve_paint_on' => $today, 'primer_id' => 1], $this->by, true);
            $aan = $aans->raiseAir(1, $this->iss[$serial], ['qty' => 1, 'assembled_by_code' => 'E0001', 'spec_ack' => true, 'act_serial_no' => 'DEMO-ACT-'.(101 + $i), 'remarks' => 'DEMO AIR'], $this->by)->aan_no;
            if ($i === 1) {
                continue; // waits for Quality
            }
            $tpi = app(TpiService::class);
            $tpi->saveOrder(1, $this->wo->wo_no, true, 'DEMO Bureau Veritas', 'Hydro and seat leak witness', $this->by);
            $tpi->saveSerial(1, $this->wo->wo_no, $serial, ['status' => 'Completed', 'stages' => ['hydro' => ['planned' => $today, 'done' => $today]]], $this->by);
            $aans->initial($aan, ['acc' => 1, 'ret' => 0, 'checks' => ['qc' => true]], $this->by);
            $aans->final($aan, ['acc' => 1, 'ret' => 0, 'cert_pack' => 'yes', 'traceability' => 'H-BODY-1'], $this->by);
            app(CertificateService::class)->create(1, $serial, $this->by);
            $floor->saveBox(1, $serial, true, 'E0001', $today, $this->by, true);
        }

        // more running cards on the BOM demo order: Butterfly valves (no 4th / 8th component row) at different stages
        foreach (['DEMO-001-003' => 'full', 'DEMO-001-004' => 'tested', 'DEMO-001-005' => 'material'] as $serial => $level) {
            $floor->saveCard(1, $serial, $this->cardValues(10 + (int) substr($serial, -1), $level, 'B'), $this->by);
        }
    }

    /**
     * Running card values (FloorService::cardData shape).
     *   material - valve details and material traceability only
     *   tested   - plus pressure tests and positioner calibration
     *   full     - every tab: functional tests, valve and actuator painting, sign-offs
     *
     * @return array<string, mixed>
     */
    private function cardValues(int $n, string $level, string $type): array
    {
        $d = app(FloorService::class)->cardData(null);
        $on = fn (int $ago) => now()->subDays($ago)->toDateString();
        $sign = fn (int $ago, string $by = 'E0001') => ['by' => $by, 'on' => $on($ago)];

        $d['valve']['f'] = ['act_serial' => 'DEMO-ACT-'.(101 + $n), 'positioner_serial' => 'DEMO-POS-'.(501 + $n)];
        $d['material']['f']['valve_type'] = $type;
        $parts = $type === 'G'
            ? ['body' => ['DEMO-BODY', 'WCB'], 'bonnet' => ['DEMO-BONNET', 'WCB'], 'plug' => ['DEMO-STEM', 'SS316'], 'seat' => ['DEMO-PLUG', 'SS316'], 'cage' => ['DEMO-CAGE', 'SS410'],
                'studs' => ['DEMO-SEAT', 'SS316'], 'nuts' => ['DEMO-STUD-B7', 'B7'], 'row8' => ['DEMO-NUT-2H', '2H']] // rows named Body, Bonnet, Stem, Plug, Cage, Seat, Stud, Nut
            : ['body' => ['DEMO-BODY', 'WCB'], 'bonnet' => ['DEMO-DISC', 'CF8M'], 'plug' => ['DEMO-SHAFT', '17-4PH'], 'cage' => ['DEMO-STUD-B7', 'B7'], 'studs' => ['DEMO-NUT-2H', '2H'],
                'nuts' => ['DEMO-COVER', 'WCB']];
        foreach ($parts as $row => [$part, $mat]) {
            $d['material']['g']['parts'][$row] = ['part' => $part, 'mat' => $mat, 'heat' => sprintf('H%02d-%s', $n, strtoupper(substr($row, 0, 3))), 'unique' => sprintf('FCC26%03d%s', $n, strtoupper($row[0])),
                'ndt' => in_array($row, ['body', 'bonnet', 'plug'], true) ? sprintf('NDT-%03d', 40 + $n) : 'NA'];
        }
        $d['material']['x'] = [['component' => 'Gland follower', 'part' => 'DEMO-GLAND', 'mat' => 'SS316', 'heat' => sprintf('H%02d-GLD', $n), 'unique' => '', 'ndt' => 'NA'],
            ['component' => 'Packing spring', 'part' => 'DEMO-SPRING', 'mat' => 'INC X750', 'heat' => sprintf('H%02d-SPR', $n), 'unique' => '', 'ndt' => 'NA']];
        if ($level === 'material') {
            return $d;
        }

        $tests = ['shell' => ['Water', '45 bar g', '3 min', 'No visible leak'], 'seat' => ['Water', '33 bar g', '2 min', 'Class IV'], 'gasket' => ['Water', '33 bar g', '2 min', 'No visible leak'],
            'packing' => ['Water', '33 bar g', '2 min', 'No visible leak'], 'actuator' => ['Air', '6 bar g', '5 min', 'No drop in pressure']];
        foreach ($tests as $test => [$medium, $pressure, $duration, $limit]) {
            $d['fat']['g']['tests'][$test] = ['medium' => $medium, 'pressure' => $pressure, 'instrument' => $test === 'actuator' ? 'DEMO-PG-07' : 'DEMO-PG-01', 'duration' => $duration,
                'limit' => $limit, 'result' => 'Satisfactory', 'remarks' => $test === 'seat' ? '2 bubbles/min' : ''];
            $d['fat']['s'][$test.'_test'] = $sign(4);
        }
        $d['position']['f'] = ['air_fail' => 'Close', 'signal_fail' => 'Close', 'power_fail' => 'Last position'];
        foreach (['0' => [4, 0], '25' => [8, 25], '50' => [12, 50], '75' => [16, 75], '100' => [20, 100]] as $row => [$ma, $pct]) {
            $d['position']['g']['calibration'][$row] = array_merge($d['position']['g']['calibration'][$row], ['pos_open' => $pct.'%', 'pos_close' => $pct.'%', 'db_open' => '0.4',
                'linearity' => '0.6', 'hysteresis' => '0.3', 'pt_open' => number_format($ma, 2).' mA', 'pt_close' => number_format($ma, 2).' mA']);
        }
        if ($level === 'tested') {
            return $d;
        }

        $d['functional']['f'] = array_merge($d['functional']['f'], ['actuator_remarks' => 'Strokes freely, no hunting', 'pt_remarks' => '4-20 mA OK', 'solenoid_remarks' => 'Trip time 2 s',
            'limit_switch_remarks' => 'Open / close set', 'sub_assembly_weight' => $type === 'G' ? '38 kg' : '29 kg', 'valve_weight' => $type === 'G' ? '64 kg' : '47 kg',
            'stroke_length' => $type === 'G' ? '20 mm' : '90 deg', 'observation' => 'Smooth stroke, no leak at gland', 'calibrated_by' => 'E0001', 'remarks' => 'Ready for painting']);
        $d['functional']['g']['stroke'] = ['open' => ['req' => '< 10 s', 'actual' => '6 s', 'result' => 'OK'], 'close' => ['req' => '< 10 s', 'actual' => '5 s', 'result' => 'OK'],
            'cycle' => ['req' => '3 cycles', 'actual' => '3 cycles', 'result' => 'OK']];
        foreach (['kit_released' => 9, 'valve_assembled' => 7, 'act_assembled' => 7, 'accessories' => 6, 'painted' => 2, 'valve_calibration' => 3] as $step => $ago) {
            $d['functional']['s'][$step] = $sign($ago);
        }
        foreach (['valve_paint' => ['WCB body', 'RAL 7035'], 'act_paint' => ['Actuator casing', 'RAL 5015']] as $tab => [, $colour]) {
            $d[$tab]['f'] = ['surface_standard' => 'ISO 8501-1 Sa 2.5', 'salt_contamination' => '< 20 mg/m2', 'surface_preparation' => 'Grit blasting', 'dust_level' => 'Class 2',
                'blasting_abrasive' => 'Steel grit G40', 'rub_test' => 'Passed', 'abrasive_contamination' => 'Nil', 'surface_profile_height' => '50-75 micron'];
            foreach (['blasting' => 6, 'primer' => 5, 'top' => 4, 'final' => 3] as $row => $ago) {
                $d[$tab]['g']['weather'][$row] = ['ambient' => '29 C', 'surface' => '31 C', 'dew' => '22 C', 'rh' => '68', 'at' => now()->subDays($ago)->format('d-m-Y').' 10:30'];
            }
            foreach (['primer' => ['Zinc rich epoxy', 'Hempadur 15590', 75], 'top' => ['Epoxy MIO', 'Hempadur 47960', 100], 'final' => ['Polyurethane', 'Hempathane 55210', 50]] as $row => [$generic, $product, $dft]) {
                $d[$tab]['g']['coating'][$row] = ['make' => 'DEMO Hempel', 'generic' => $generic, 'product' => $product, 'batch' => sprintf('B%s-%02d', strtoupper($row[0]), $n),
                    'expiry' => now()->addMonths(8)->format('d-m-Y'), 'expiry2' => $row === 'primer' ? now()->addMonths(11)->format('d-m-Y') : '', 'coats' => '1', 'curing' => '16 h',
                    'req_dft' => $dft.' micron', 'act_dft' => ($dft + 8).' micron', 'colour' => $row === 'final' ? $colour : 'Grey'];
            }
            $d[$tab]['s'] = ['performed' => $sign(3), 'inspected' => $sign(2), 'reviewed' => $sign(2)];
        }

        return $d;
    }

    /** PPC masters, assembly orders for valve assembly and painting, paint index, a validation test, a resource and the paint instruments plan. */
    private function ppc(): void
    {
        foreach (['1' => 'Actuator Assembly', '2' => 'Actuator Painting', '3' => 'Accessories & Tubing', '4' => 'Hydro Test', '5' => 'Valve Assembly', '6' => 'Valve Painting'] as $code => $name) {
            DB::table('ppc_ao_types')->insertOrIgnore(['code' => $code, 'description' => $name, 'active' => true]);
            DB::table('ppc_variants')->insertOrIgnore(['ao_type' => $code, 'code' => '1', 'description' => "Standard {$name}", 'active' => true]);
        }
        DB::table('ppc_ao_statuses')->insertOrIgnore(['code' => '0', 'description' => 'Raised', 'active' => true]);
        foreach ([['V10', '5', 1, 'Body and bonnet assembly', 3], ['V20', '5', 1, 'Trim fitting', 2], ['V30', '5', 2, 'Torque check', 1], ['P10', '6', 1, 'Surface preparation and primer', 2], ['P20', '6', 1, 'Top coat', 2]] as [$code, $type, $level, $desc, $days]) {
            DB::table('ppc_activities')->insertOrIgnore(['code' => $code, 'ao_type' => $type, 'description' => $desc, 'variant_code' => '1', 'level' => $level, 'ref_docs' => 'DEMO-WI-'.$code, 'active' => true]);
            DB::table('ppc_activity_leaddays')->insertOrIgnore(['code' => $code, 'inch1to4' => $days, 'inch6to14' => $days + 1, 'inch16up' => $days + 2, 'active' => true]);
        }
        DB::table('ppc_paints')->insertOrIgnore(['code' => 'PNT1', 'description' => 'DEMO Epoxy zinc primer', 'vol_solids' => 55, 'active' => true]);
        DB::table('ppc_coating_systems')->insertOrIgnore(['code' => 'CS001', 'coat_seq' => 1, 'paint_part' => 'PNT1', 'coats' => 2, 'dft' => 120, 'active' => true]);
        foreach ($this->valves as $serial) {
            DB::table('ppc_serial_specs')->insertOrIgnore(['wo_no' => $this->wo->wo_no, 'serial_no' => $serial, 'valve_size' => '4', 'description' => 'Globe control valve 4in #300']);
        }
        $ppc = app(PpcService::class);
        // the paint index comes first: a painting order needs it
        foreach ($this->valves as $serial) {
            $ppc->saveIndex($this->wo->wo_no, $serial, '6', 'CS001', 'E0001');
        }
        $orders = app(AssemblyOrderService::class);
        $orders->raise(1, '5', $this->wo->wo_no, $this->valves, [['code' => 'V10', 'witness' => 'NA', 'lead_days' => 3], ['code' => 'V20', 'witness' => 'W1', 'lead_days' => 2]], 'DEMO valve assembly', '', 'E0001');
        $orders->raise(1, '6', $this->wo->wo_no, [$this->valves[0]], [['code' => 'P10', 'witness' => 'NA', 'lead_days' => 2]], 'DEMO painting', '', 'E0001');

        $ppc->reschedule($this->wo->wo_no, $this->valves[2], now()->addDays(40)->toDateString(), 'E0001');
        DB::table('ppc_test_types')->insertOrIgnore(['code' => '1', 'description' => 'Additional Validation Test']);
        DB::table('ppc_test_descriptions')->insertOrIgnore(['code' => '01', 'description' => 'Flow characteristic test', 'type_code' => '1', 'active' => true]);
        $ppc->raiseValidation(['wo_no' => $this->wo->wo_no, 'serial_no' => $this->valves[0], 'test_type' => '1', 'test_code' => '01', 'requested_by' => 'Customer'], 'E0001');
        $ppc->planValidation((int) DB::table('ppc_validations')->max('id'), now()->addDays(10)->toDateString(), 'E0001');

        DB::table('bom_part_numbers')->insertOrIgnore(['part_number' => 'DEMO-PRESS', 'description' => 'DEMO Hydro test press 100T', 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ppc_res_groups')->insertOrIgnore(['code' => '1', 'description' => 'Test equipment']);
        DB::table('ppc_res_sub_groups')->insertOrIgnore(['group_code' => '1', 'code' => '2', 'description' => 'Hydro presses']);
        DB::table('ppc_calib_statuses')->insertOrIgnore(['code' => '1', 'description' => 'Calibrated']);
        $ppc->saveResource(['part_number' => 'DEMO-PRESS', 'group_code' => '1', 'sub_group_code' => '2', 'capability' => '100T up to 12in #600', 'calib_status' => '1',
            'next_assess_on' => now()->addMonths(3)->toDateString(), 'replace_on' => now()->addYears(5)->toDateString(), 'avail_qty' => 1, 'max_flag' => true, 'active' => true], 'E0001');
        DB::table('ppc_inst_types')->insertOrIgnore(['code' => '1', 'description' => 'Painting condition']);
        $ppc->saveInstruments(null, now()->toDateString(), [['inst_type' => '1', 'equipment' => 'DEMO DFT gauge Elcometer 456', 'calibrated_on' => now()->subMonths(2)->toDateString(), 'due_on' => now()->addMonths(10)->toDateString()]], 'E0001');
    }

    /** Product Release: FG to ship days, shipment lot, MS-6C reschedule, and a despatch of the finished valve (despatches come from the VB6 invoice). */
    private function release(): void
    {
        $release = app(ReleaseService::class);
        foreach (['VD' => [3, 4], 'VE' => [5, 7], 'SD' => [2, 2]] as $code => [$fg, $pack]) {
            $release->saveShipDays($code, $fg, $pack, 'E0001');
        }
        $release->saveLot(1, $this->wo->wo_no, $this->valves, 1, 'E0001', true);
        $release->rescheduleMs6c(1, $this->wo->wo_no, $this->valves[0], now()->addDays(3)->toDateString(), 'E0001');
        DB::table('rel_despatches')->insert(['unit' => 1, 'invoice_no' => 'DEMO/INV/0001', 'item_no' => 1, 'invoice_date' => now()->toDateString(), 'wo_no' => $this->wo->wo_no,
            'serial_no' => $this->valves[0], 'qty' => 1, 'returned_qty' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mrp_serials')->where('serial_no', $this->valves[0])->update(['despatch_qty' => 1]);
    }

    /** A few documents for the other Stores / Quality screens: a returnable DC, a stock check, a line rejection. */
    private function sideDocuments(): void
    {
        $supplier = Supplier::query()->where('code', 'D901')->value('id');
        app(DcService::class)->raise('returnable', 1, ['dc_date' => now()->toDateString(), 'supplier_id' => $supplier, 'remarks' => 'DEMO: pattern sent for repair'], [['part_number' => 'DEMO-BAR', 'qty' => 100]], $this->by);
        app(StockDocService::class)->adjust(1, 'DEMO-BONNET', 2, 'DEMO stock check: 1 bonnet found damaged', $this->by);
        app(LineRejectionService::class)->raise(1, ['source' => 'S', 'lr_date' => now()->toDateString(), 'part_number' => 'DEMO-POSITIONER', 'qty' => 1, 'remarks' => 'DEMO: display not working'], $this->by);
    }
}

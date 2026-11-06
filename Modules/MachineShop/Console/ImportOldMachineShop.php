<?php

namespace Modules\MachineShop\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports machine shop masters, shop orders, log sheet and SRNs. No stock moves here: the imported balances already include
 * them. Matched on code or document number, so safe to run again.
 */
class ImportOldMachineShop extends Command
{
    protected $signature = 'machineshop:import-old {folder} {--unit=1}';

    protected $description = 'Import machine shop data from the old ERP';

    public function handle(): int
    {
        $dir = rtrim($this->argument('folder'), '/\\');
        $unit = (int) $this->option('unit');
        $now = now();
        $s = fn ($v, int $max = 255) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);
        $d = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateString();
        $n = fn ($v) => is_numeric(trim((string) $v)) ? (float) $v : 0.0;
        $yes = fn ($v) => in_array(strtolower(trim((string) $v)), ['true', '1'], true);
        $rows = fn (string $file) => CsvReader::rows("{$dir}/{$file}.csv");

        $types = collect($rows('Machinetypemaster'))->pluck('machinetype', 'sno');
        foreach ($rows('machinemaster') as $r) {
            DB::table('ms_machines')->updateOrInsert(['code' => trim($r['mccode'])], ['name' => trim((string) $r['mcname']), 'machine_type' => $s($types[trim((string) $r['machinetype'])] ?? null, 60), 'make' => $s($r['make'], 80), 'hourly_cost' => $n($r['totalcostmc']), 'inactive' => $yes($r['inactive']), 'updated_at' => $now]);
        }
        foreach ($rows('operationmaster') as $r) {
            DB::table('ms_operations')->updateOrInsert(['code' => trim($r['opcode'])], ['name' => trim((string) $r['opname']), 'stellite' => $yes($r['stellite']), 'updated_at' => $now]);
        }
        foreach ($rows('Shoporder_Cancelreasons') as $r) {
            DB::table('ms_cancel_reasons')->updateOrInsert(['id' => (int) $n($r['sno'])], ['reason' => trim((string) $r['reasonforcancellation'])]);
        }
        foreach ($rows('SRNreturnreason') as $r) {
            DB::table('ms_return_reasons')->updateOrInsert(['id' => (int) $n($r['sno'])], ['reason' => trim((string) $r['srnreturnreason'])]);
        }
        foreach ($rows('MCS_WPSbasemaster') as $r) {
            $kind = $yes($r['weldtype']) ? 'weld_type' : ($yes($r['weldingprocess']) ? 'process' : ($yes($r['qualifiedthickenss']) ? 'thickness' : ($yes($r['filtermetal']) && ! $yes($r['basemateiral']) ? 'filler_metal' : 'base_material')));
            DB::table('ms_wps_base')->updateOrInsert(['id' => (int) $n($r['code'])], ['kind' => $kind, 'description' => trim((string) $r['description']), 'updated_by_code' => $s($r['updatedby'], 20), 'updated_at' => $now]);
            if ($yes($r['basemateiral']) && $yes($r['filtermetal'])) { // old rows can be both; the new table keeps one kind per row
                DB::table('ms_wps_base')->updateOrInsert(['kind' => 'filler_metal', 'description' => trim((string) $r['description'])], ['updated_by_code' => $s($r['updatedby'], 20), 'updated_at' => $now]);
            }
        }

        foreach ($rows('shopordermaster') as $r) {
            $no = trim($r['orderno']);
            DB::table('ms_shop_orders')->updateOrInsert(['order_no' => $no], ['unit' => $unit, 'order_date' => $d($r['orderdate']) ?? $now->toDateString(), 'part_number' => trim((string) $r['fpartnum']), 'qty' => $n($r['fqty']), 'req_date' => $d($r['reqcomdate']), 'exp_date' => $d($r['expcomdate']), 'org_exp_date' => $d($r['orgexpcomdate']), 'serial_no' => $s($r['serialnum'], 40),
                'raised_by_code' => $s($r['soraisedemp'], 20), 'prod_status' => (int) $n($r['prodadvcomp']), 'prod_by_code' => $s($r['prodadvcompemp'], 20), 'eng_required' => $yes($r['enggadvreq']), 'eng_done' => $yes($r['enggadvcomp']), 'eng_by_code' => $s($r['enggadvcompemp'], 20), 'issued' => $yes($r['issflag']),
                'acc_qty' => $n($r['faccqty']), 'rej_qty' => $n($r['frejqty']), 'can_qty' => $n($r['canqty']), 'crn_qty' => $n($r['crnqty']), 'sc_flag' => $yes($r['scflag']), 'sc_qty' => $n($r['scqty']), 'sc_from_seq' => (int) $n($r['fromopseq']) ?: null, 'sc_to_seq' => (int) $n($r['toopseq']) ?: null, 'sc_req_date' => $d($r['reqdate']), 'sc_po_qty' => $n($r['poqty']), 'sc_dc_qty' => $n($r['scdcqty']), 'sc_ret_dc_qty' => $n($r['scretdcqty']),
                'grn_acc_qty' => $n($r['grnaccqty']), 'grn_rej_qty' => $n($r['grnrejqty']), 'sc_by_code' => $s($r['scaemp'], 20), 'est_cost' => $n($r['estunitcost']), 'act_cost' => $n($r['actunitcost']), 'cancel_by_code' => $s($r['cancelemp'], 20), 'cancel_on' => $d($r['canceldate']), 'prod_cancel_by_code' => $s($r['prodcancelemp'], 20), 'prod_cancel_on' => $d($r['prodcanceldate']),
                'cancel_reason_id' => (int) $n($r['cancellation_reasons']) ?: null, 'cancel_remarks' => $s($r['cancellationremarks'], 300), 'delay_reason' => $s($r['reasonfordelay'], 200), 'updated_at' => $now]);
        }
        $orders = DB::table('ms_shop_orders')->pluck('id', 'order_no');
        $old = fn (string $file, string $key) => collect($rows($file))->filter(fn ($r) => isset($orders[trim((string) $r[$key])]));

        $materials = $old('shoporderrmdetails', 'orderno');
        $operations = $old('shoporderopmaster', 'orderno');
        $entries = $old('shoporderopdetails', 'orderno');
        $touched = $orders->only($materials->pluck('orderno')->merge($operations->pluck('orderno'))->merge($entries->pluck('orderno'))->map(fn ($v) => trim($v))->unique()->all())->values();
        DB::table('ms_order_materials')->whereIn('order_id', $touched)->delete();
        DB::table('ms_order_operations')->whereIn('order_id', $touched)->delete();
        DB::table('ms_op_entries')->whereIn('order_id', $touched)->whereNull('log_id')->delete();
        foreach ($materials as $r) {
            DB::table('ms_order_materials')->insert(['order_id' => $orders[trim($r['orderno'])], 'sno' => (int) $n($r['sno']), 'part_number' => trim((string) $r['rpartnum']), 'qty' => $n($r['rqty']), 'heat_no' => $s($r['heatno'], 40), 'issued_qty' => $n($r['issqty']), 'unit_value' => $n($r['partunitvalue']), 'issued_by_code' => $s($r['soissempcode'], 20), 'issued_on' => $d($r['issdate'])]);
        }
        foreach ($operations as $r) {
            DB::table('ms_order_operations')->insert(['order_id' => $orders[trim($r['orderno'])], 'sno' => (int) $n($r['sno']), 'op_code' => trim((string) $r['opcode']), 'machine_code' => trim((string) $r['mccode']), 'run_time' => $n($r['runtime']), 'set_time' => $n($r['settime']), 'est_cost' => $n($r['estunitcost']), 'act_cost' => $n($r['actunitcost']), 'by_code' => $s($r['somempcode'], 20)]);
        }
        foreach ($entries as $r) {
            DB::table('ms_op_entries')->insert(['order_id' => $orders[trim($r['orderno'])], 'seq' => (int) $n($r['ordersno']), 'op_code' => $s($r['opcode'], 20), 'machine_code' => $s($r['mccode'], 20), 'qty' => $n($r['opqty']), 'acc_qty' => $n($r['accqty']), 'rw_qty' => $n($r['rwqty']), 'rej_qty' => $n($r['rejqty']), 'rw_done_qty' => $n($r['rwdoneqty']), 'rework' => (int) $n($r['rwsno']) > 0,
                'op_date' => $d($r['opdate']), 'shift' => $s($r['shift'], 2), 'operator_code' => $s($r['soopemp'], 20), 'act_run' => $n($r['actruntime']), 'act_set' => $n($r['actsettime']), 'act_cost' => $n($r['actunitcost']), 'qa_by_code' => $s($r['soqaemp'], 20), 'qa_on' => $d($r['qadate']), 'remarks' => $s($r['remarks'], 300)]);
        }

        $minutes = function ($v) {
            $v = trim((string) $v);

            return $v === '' ? 0 : (int) Carbon::parse('1900-01-01 00:00:00')->diffInMinutes(Carbon::parse($v));
        };
        $logs = iterator_to_array($rows('DailyProductionlogsheet'), false);
        DB::table('ms_log_sheet')->where('unit', $unit)->whereNull('entered_by_code')->delete();
        foreach ($logs as $r) {
            DB::table('ms_log_sheet')->insert(['unit' => $unit, 'log_date' => $d($r['prod_date']) ?? $now->toDateString(), 'shift' => mb_substr(trim((string) $r['shift']), 0, 2), 'operator_code' => trim((string) $r['operatorcode']), 'order_no' => trim((string) $r['prod_refno']), 'seq' => (int) $n($r['seqno']) ?: null, 'machine_code' => $s($r['mccode'], 20), 'op_code' => $s($r['opcode'], 20), 'part_number' => $s($r['partnumber'], 60),
                'op_qty' => $n($r['opqty']), 'acc_qty' => $n($r['accqty']), 'rw_qty' => $n($r['rewqty']), 'rej_qty' => $n($r['rejqty']), 'not_completed_qty' => $n($r['notcompletedqty']), 'start_at' => trim((string) $r['start_time']) === '' ? null : Carbon::parse($r['start_time']), 'end_at' => trim((string) $r['end_time']) === '' ? null : Carbon::parse($r['end_time']),
                'setting_min' => $minutes($r['setting_time']), 'breakdown_min' => $minutes($r['breakdown_time']), 'cycle_min' => $minutes($r['cycle_time']), 'rework' => $yes($r['reworkflag']), 'posted' => $yes($r['updateshoporder']), 'remarks' => $s($r['remarks'], 300), 'created_at' => $now, 'updated_at' => $now]);
        }

        $parts = DB::table('ms_shop_orders')->pluck('part_number', 'order_no')->merge(DB::table('str_line_rejections')->pluck('part_number', 'lr_no'));
        $srns = iterator_to_array($rows('SRNpartdetails'), false);
        foreach ($srns as $r) {
            $order = trim((string) $r['ordernumber']);
            DB::table('ms_srns')->updateOrInsert(['srn_no' => trim($r['srnno'])], ['unit' => $unit, 'srn_date' => $d($r['srndate']) ?? $now->toDateString(), 'order_no' => $order, 'ret_srn_no' => $s($r['retsrnno'], 20), 'part_number' => (string) ($parts[$order] ?? ''), 'heat_no' => $s($r['heatnum'], 40), 'raised_qty' => $n($r['raisedqty']), 'accepted_qty' => $n($r['acceptedqty']), 'scrap_qty' => $n($r['scrapqty']),
                'nrdc_qty' => $n($r['nrdcqty']), 'return_qty' => $n($r['returnqty']), 'process_def_qty' => $n($r['procdefqty']), 'material_def_qty' => $n($r['matdefqty']), 'raised_by_code' => $s($r['raiseempcode'], 20), 'prod_remarks' => $s($r['prodremark'], 300), 'qa_by_code' => $s($r['qaempcode'], 20), 'qa_on' => $d($r['qadate']), 'qa_remarks' => $s($r['qaremark'], 300),
                'return_reason_id' => (int) $n($r['srnreturnreasonsno']) ?: null, 'return_operator_code' => $s($r['srnreturnoperatorempcode'], 20), 'supplier_id' => DB::table('pur_suppliers')->where('code', trim((string) $r['vencode']))->value('id'), 'store_received' => $yes($r['storerecd']), 'store_by_code' => $s($r['storeempcode'], 20), 'store_on' => $d($r['storerecddt']), 'updated_at' => $now]);
        }
        // Sub-contract POs: their shop order and input materials. The latest amendment of a base PO holds the current figures.
        foreach ($rows('POMaster') as $r) {
            if (trim((string) ($r['soorderno'] ?? '')) !== '') {
                DB::table('pur_orders')->where('po_no', trim($r['ponum']))->update(['shop_order_no' => trim($r['soorderno'])]);
            }
        }
        $pos = DB::table('pur_orders')->get(['po_no', 'base_no', 'amendment_no'])->keyBy('po_no');
        $latest = [];
        foreach ($rows('POSubDCPartDetails') as $r) {
            $po = $pos[trim((string) $r['ponum'])] ?? null;
            if ($po === null) {
                continue;
            }
            $key = $po->base_no.'|'.trim((string) $r['partnum']).'|'.trim((string) $r['partnumr']);
            if (! isset($latest[$key]) || $latest[$key]['amendment'] <= (int) $po->amendment_no) {
                $latest[$key] = ['amendment' => (int) $po->amendment_no, 'base_no' => $po->base_no, 'output_part' => trim((string) $r['partnum']), 'input_part' => trim((string) $r['partnumr']), 'qty' => $n($r['partqty']), 'unit_value' => $n($r['partunitvalue']), 'sent_qty' => $n($r['partqtysent']), 'returned_qty' => $n($r['partqtyret'])];
            }
        }
        foreach ($latest as $m) {
            unset($m['amendment']);
            DB::table('pur_order_sub_materials')->updateOrInsert(['base_no' => $m['base_no'], 'output_part' => $m['output_part'], 'input_part' => $m['input_part']], $m);
        }
        $this->info(count($latest).' sub-contract material rows');
        $this->info(count($orders).' shop orders, '.$operations->count().' operations, '.$entries->count().' entries, '.count($logs).' log rows, '.count($srns).' SRNs');

        return self::SUCCESS;
    }
}

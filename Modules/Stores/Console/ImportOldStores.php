<?php

namespace Modules\Stores\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports Stores data from CSV exports of the old tables (files named after the tables in {folder}):
 * Preferences, TransporterMaster, StockMaster, ratemaster, GRNMaster, GRNPartDetails.
 * GRNs are matched on number, so it is safe to run again. Stock is only loaded while no real movements exist.
 */
class ImportOldStores extends Command
{
    protected $signature = 'stores:import-old {folder} {--unit=1}';

    protected $description = 'Import stock and GRNs from the old ERP';

    public function handle(): int
    {
        $dir = rtrim($this->argument('folder'), '/\\');
        $unit = (int) $this->option('unit');
        $now = now();
        $s = fn ($v, int $max = 255) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);
        $d = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateString();
        $n = fn ($v) => is_numeric(trim((string) $v)) ? (float) $v : 0.0;

        foreach (CsvReader::rows("{$dir}/TransporterMaster.csv") as $t) {
            DB::table('str_transporters')->updateOrInsert(['id' => (int) $t['id']], ['name' => $s($t['transporter'], 100) ?? 'Unknown', 'vehicle_no' => $s($t['vechileno'], 30), 'vehicle_name' => $s($t['vechilename'], 50),
                'mobile' => $s($t['mobileno'], 20), 'email' => $s($t['emailid'], 80), 'gst_no' => $s($t['tgstno'], 20), 'updated_at' => $now]);
        }

        $open = null;
        foreach (CsvReader::rows("{$dir}/Preferences.csv") as $p) {
            $open = Carbon::parse($p['stockcldate'])->startOfMonth();
        }
        DB::table('str_settings')->updateOrInsert(['unit' => $unit], ['open_month' => $open->toDateString(), 'updated_at' => $now]);
        $this->info('Open month: '.$open->format('M Y'));

        // ---- Stock: balances and one opening movement each
        if (DB::table('str_stock_movements')->where('unit', $unit)->where('type', '!=', 'opening')->exists()) {
            $this->warn('Stock movements exist: stock not reloaded.');
        } else {
            $rates = [];
            foreach (CsvReader::rows("{$dir}/ratemaster.csv") as $r) {
                $rates[trim($r['partnum'])] = $n($r['unitvalue']);
            }
            DB::table('str_stock_movements')->where('unit', $unit)->delete();
            DB::table('str_stock')->where('unit', $unit)->delete();
            $stock = $moves = [];
            foreach (CsvReader::rows("{$dir}/StockMaster.csv") as $r) {
                $part = trim($r['partnum']);
                $qty = round($n($r['stockonhand']), 3);
                $rate = $rates[$part] ?? $n($r['unitvalue']);
                $stock[] = ['unit' => $unit, 'part_number' => $part, 'on_hand' => $qty, 'import_qty' => $n($r['stockimport']), 'scrap' => $n($r['stockscrap']), 'nrdc' => $n($r['stocknrdc']),
                    'unit_value' => $rate, 'non_moving' => (int) $n($r['nonmovingcheck']) > 0, 'created_at' => $now, 'updated_at' => $now];
                if ($qty != 0.0) {
                    $moves[] = ['unit' => $unit, 'part_number' => $part, 'moved_on' => $open->toDateString(), 'type' => 'opening', 'doc_no' => null, 'qty_in' => max(0, $qty), 'qty_out' => max(0, -$qty),
                        'balance' => $qty, 'unit_value' => $rate, 'remarks' => 'Balance taken over from the old ERP', 'created_at' => $now, 'updated_at' => $now];
                }
            }
            foreach (array_chunk($stock, 1000) as $chunk) {
                DB::table('str_stock')->insert($chunk);
            }
            foreach (array_chunk($moves, 1000) as $chunk) {
                DB::table('str_stock_movements')->insert($chunk);
            }
            $this->info('Stock: '.count($stock).' parts, '.count($moves).' with a balance');
        }

        // ---- GRNs
        $suppliers = DB::table('pur_suppliers')->pluck('id', 'code');
        $orders = DB::table('pur_orders')->pluck('id', 'po_no');
        $currencies = DB::table('pur_orders')->pluck('currency_id', 'po_no');
        $ids = [];
        foreach (CsvReader::rows("{$dir}/GRNMaster.csv") as $g) {
            $no = trim($g['grnum']);
            $po = trim($g['ponum']);
            DB::table('str_grns')->updateOrInsert(['grn_no' => $no], ['unit' => $unit, 'grn_date' => $d($g['grdate']) ?? $open->toDateString(), 'order_id' => $orders[$po] ?? null, 'po_no' => $po,
                'po_date' => $d($g['podate']), 'po_type' => (int) $n($g['potype']), 'supplier_id' => $suppliers[trim($g['vendorcode'])] ?? null, 'supplier_name' => $s($g['vencmpname'], 120),
                'invoice_no' => $s($g['veninvnum'], 40), 'invoice_date' => $d($g['veninvdate']), 'gate_no' => $s($g['gateslno'], 20), 'gate_date' => $d($g['gatedate']),
                'transporter_id' => DB::table('str_transporters')->where('id', (int) $n($g['transporterid']))->value('id'), 'lr_no' => $s($g['lrno'], 40), 'stores_remarks' => $s($g['remarks_chk'], 500),
                'status' => (int) $n($g['grnstatus']), 'currency_id' => $currencies[$po] ?? null, 'exchange_rate' => $n($g['grxchangerate']) ?: null, 'total_value' => $n($g['grntotal']), 'qa_date' => $d($g['grqadate']),
                'qa_by_code' => $s($g['empcodegoodschkd'], 20), 'qa_remarks' => $s($g['remarks_insp'], 500), 'qc_delay_reason_id' => (int) $n($g['qcdelayreasonid']) ?: null, 'bill_no' => $s($g['billno'], 40),
                'bill_date' => $d($g['billdate']), 'bill_pass_no' => $s($g['grnbillpassordno'], 30), 'bill_pass_date' => $d($g['grnbillpassdate']), 'created_by_code' => $s($g['empcodegoodsrecd'], 20), 'created_at' => $now, 'updated_at' => $now]);
        }
        $ids = DB::table('str_grns')->pluck('id', 'grn_no');
        $parts = DB::table('bom_part_numbers')->get(['part_number', 'description', 'uom'])->keyBy('part_number');
        $lines = [];
        foreach (CsvReader::rows("{$dir}/GRNPartDetails.csv") as $l) {
            $id = $ids[trim($l['grnum'])] ?? null;
            if ($id === null) {
                continue;
            }
            $part = trim($l['partnum']);
            $accept = $n($l['grqtyaccept']);
            $quarAcc = $n($l['grqtyquaracc']);
            $cond = $n($l['condacc']);
            $lines[] = ['grn_id' => $id, 'line_no' => (int) $n($l['grsno']), 'part_number' => $part, 'description' => $parts[$part]->description ?? null, 'uom' => $parts[$part]->uom ?? null, 'batch_no' => $s($l['grpartbatchnum'], 40),
                'qty_received' => $n($l['grqtyrecd']), 'qty_accepted' => max(0, $accept - $quarAcc - $cond), 'qty_quarantine' => $n($l['grqtyquar']), 'qty_quarantine_accepted' => $quarAcc, 'qty_conditional' => $cond,
                'qty_rework' => $n($l['reworkq']), 'qty_rejected' => $n($l['grqtyreject']), 'qty_scrap' => $n($l['scrapq']), 'qty_nrdc' => $n($l['nrdcqty']), 'unit_value' => $n($l['grunitvalue']), 'tax_unit_value' => $n($l['grtaxunitvalue']),
                'weight' => $n($l['weight']) ?: null, 'hs_code' => $s($l['hscode'], 20), 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('str_grn_lines')->whereIn('grn_id', array_unique(array_column($lines, 'grn_id')))->delete();
        foreach (array_chunk($lines, 500) as $chunk) {
            DB::table('str_grn_lines')->insert($chunk);
        }
        $this->info('GRNs: '.$ids->count().', lines: '.count($lines));

        return self::SUCCESS;
    }
}

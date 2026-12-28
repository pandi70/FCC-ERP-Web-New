<?php

namespace Modules\Release\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports Product Release data from CSV exports of the old ERP in {folder} (scripts/export-old-release.ps1 writes them):
 *   SHI_FGtoShipDays, SHI_ShipmentLot, SHI_MS6CRescheduleDate   matched on their keys, safe to run again
 *   Despatches       old invoice lines less sales returns         replaces the unit's rows (a nightly copy)
 *   SerialDespatch   WODetails.despatchqty                        sets mrp_serials.despatch_qty
 *   ShipmentDays     PlnManufacturingSchedule.ShipmentMS6         sets ppc_schedule_dates.shipment_days
 * A file that is not there is skipped.
 */
class ImportOldRelease extends Command
{
    protected $signature = 'release:import-old {folder} {--unit=1}';

    protected $description = 'Import Product Release data and despatches from the old ERP';

    public function handle(): int
    {
        $dir = rtrim((string) $this->argument('folder'), '/\\');
        $unit = (int) $this->option('unit');
        $s = fn ($v, int $max = 255) => ($v = trim((string) $v)) === '' || $v === 'NULL' ? null : mb_substr($v, 0, $max);
        $n = fn ($v) => is_numeric(trim((string) $v)) ? (float) $v : 0.0;
        $d = fn ($v) => ($v = trim((string) $v)) === '' || $v === 'NULL' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateString();
        $now = now();
        $file = function (string $name) use ($dir) {
            $path = "{$dir}/{$name}.csv";
            if (! is_file($path)) {
                $this->warn("{$name}.csv not found: skipped.");

                return null;
            }

            return $path;
        };

        if ($path = $file('SHI_FGtoShipDays')) {
            $count = 0;
            foreach (CsvReader::rows($path) as $r) {
                if ($code = $s(strtoupper((string) $r['ordertype']), 6)) {
                    DB::table('rel_fg_ship_days')->updateOrInsert(['wo_type_code' => $code], ['fg_to_pack' => (int) $n($r['fgtopack']), 'pack_to_ship' => (int) $n($r['packtoship']), 'created_at' => $now, 'updated_at' => $now]);
                    $count++;
                }
            }
            $this->info("FG to ship days: {$count}");
        }

        foreach (['SHI_ShipmentLot' => ['rel_shipment_lots', 'lotnum', 'lot_no'], 'SHI_MS6CRescheduleDate' => ['rel_ms6c_reschedules', 'ms6cdate', 'ms6c_date']] as $name => [$table, $from, $to]) {
            if ($path = $file($name)) {
                $count = 0;
                foreach (CsvReader::rows($path) as $r) {
                    $serial = $s($r['serialnum'], 40);
                    $value = $to === 'lot_no' ? (int) $n($r[$from]) : $d($r[$from]);
                    if ($serial === null || ! $value) {
                        continue;
                    }
                    DB::table($table)->updateOrInsert(['serial_no' => $serial], ['unit' => $unit, 'wo_no' => (string) $s($r['wonum'], 20), $to => $value, 'updated_by_code' => $s($r['updatedby'] ?? null, 20),
                        'created_at' => $d($r['updateddate'] ?? null) ?? $now, 'updated_at' => $d($r['updateddate'] ?? null) ?? $now]);
                    $count++;
                }
                $this->info("{$name}: {$count}");
            }
        }

        if ($path = $file('Despatches')) {
            $rows = [];
            foreach (CsvReader::rows($path) as $r) {
                if (($no = $s($r['invoiceno'], 30)) === null) {
                    continue;
                }
                $rows[$no.'|'.(int) $n($r['itemno'])] = ['unit' => $unit, 'invoice_no' => $no, 'item_no' => (int) $n($r['itemno']), 'invoice_date' => $d($r['invoicedate']), 'shipment_date' => $d($r['shipmentdate']),
                    'are_no' => $s($r['are1no'], 40), 'wo_no' => $s($r['oano'], 20), 'serial_no' => $s($r['woserialnum'], 40), 'qty' => $n($r['qty']), 'returned_qty' => $n($r['retqty']), 'created_at' => $now, 'updated_at' => $now];
            }
            DB::transaction(function () use ($unit, $rows) {
                DB::table('rel_despatches')->where('unit', $unit)->delete();
                foreach (array_chunk(array_values($rows), 500) as $chunk) {
                    DB::table('rel_despatches')->insert($chunk);
                }
            });
            $this->info('Despatches: '.count($rows));
        }

        if ($path = $file('SerialDespatch')) {
            $count = 0;
            foreach (CsvReader::rows($path) as $r) {
                $count += DB::table('mrp_serials')->where('wo_no', trim((string) $r['wonum']))->where('serial_no', trim((string) $r['serialnum']))->update(['despatch_qty' => $n($r['despatchqty'])]);
            }
            $this->info("Serial despatched quantities: {$count}");
        }

        if ($path = $file('ShipmentDays')) {
            $count = 0;
            foreach (CsvReader::rows($path) as $r) {
                $count += DB::table('ppc_schedule_dates')->where('serial_no', trim((string) $r['serialnum']))->update(['shipment_days' => (int) $n($r['shipmentms6'])]);
            }
            $this->info("Shipment days: {$count}");
        }

        return self::SUCCESS;
    }
}

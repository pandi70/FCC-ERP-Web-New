<?php

namespace Modules\Mrp\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports what MRP reads from CSV exports in {folder}: WODetails, BOMMaster, BOMDetailMaster, BOMClusterDetailMaster,
 * ISSOrder, ISSOrderPartDetails, BOMERResourceRequirements. Replaces the rows each time, so it is safe to run again.
 */
class ImportOldMrp extends Command
{
    protected $signature = 'mrp:import-old {folder} {--unit=1}';

    protected $description = 'Import serials, assembly BOMs and issue orders from the old ERP';

    public function handle(): int
    {
        $dir = rtrim($this->argument('folder'), '/\\');
        $unit = (int) $this->option('unit');
        $now = now();
        $s = fn ($v, int $max = 255) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);
        $d = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateString();
        $n = fn ($v) => is_numeric(trim((string) $v)) ? (float) $v : 0.0;
        $yes = fn ($v) => in_array(strtolower(trim((string) $v)), ['true', '1'], true);

        // Only rows of the old ERP are replaced: BOMs and serials made in the web ERP stay
        $load = function (string $table, string $file, callable $map, ?string $key = null) use ($dir) {
            $rows = [];
            foreach (CsvReader::rows("{$dir}/{$file}.csv") as $r) {
                if (($row = $map($r)) !== null) {
                    $rows[] = $row;
                }
            }
            if ($key === null) {
                DB::table($table)->delete();
            } else {
                foreach (array_chunk(array_unique(array_column($rows, $key)), 500) as $keys) {
                    DB::table($table)->whereIn($key, $keys)->delete();
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table($table)->insert($chunk);
            }
            $this->info("{$table}: ".count($rows));
        };

        $seen = [];
        $load('mrp_serials', 'WODetails', function ($r) use ($s, $d, $n, $unit, $now, &$seen) {
            $key = trim($r['wonum']).'|'.trim($r['serialnum']);
            if (isset($seen[$key]) || trim($r['serialnum']) === '') {
                return null;
            }
            $seen[$key] = true;

            return ['unit' => $unit, 'wo_no' => trim($r['wonum']), 'serial_no' => trim($r['serialnum']), 'tag_no' => $s($r['tagnum'], 60), 'spare' => in_array(strtolower(trim((string) ($r['spareflag'] ?? ''))), ['true', '1'], true), 'bom_no' => $s($r['bomnum'], 20), 'qty' => $n($r['spareqty']), 'issued_qty' => $n($r['spareissqty']),
                'fg_to_component_qty' => $n($r['fgtocqty'] ?? 0), 'assembly_date' => $d($r['assschdate']), 'delivery_date' => $d($r['delschdate']), 'status' => (int) $n($r['sstatus']), 'old_status' => (int) $n($r['oldsstatus']),
                'hold_status' => $s($r['holdstatus'], 2), 'manufacture_status' => $s($r['manufacturestatus'], 20), 'created_at' => $now, 'updated_at' => $now];
        }, 'serial_no');
        $load('bom_assemblies', 'BOMMaster', fn ($r) => ['bom_no' => trim($r['bomnum']), 'bom_date' => $d($r['bomdate']), 'wo_no' => $s($r['wonum'], 20), 'serial_no' => $s($r['serialnum'], 40), 'status' => (int) $n($r['bomstatus']),
            'process_status' => (int) $n($r['bomprocessstatus']), 'automation' => $yes($r['automation']), 'planned_delivery' => $d($r['plexworksdeliverydate']), 'planned_by' => $s($r['plemp'], 20), 'created_by_code' => $s($r['bomempcode'], 20),
            'old_bom_no' => $s($r['oldbomnum'], 20), 'tag_no' => $s($r['tagnum'], 60), 'stage' => (int) $n($r['bomstatus']) !== 2 ? 'draft' : ((int) $n($r['bomprocessstatus']) === 4 ? 'superseded' : 'live'),
            'created_at' => $now, 'updated_at' => $now], 'bom_no');
        $load('bom_assembly_lines', 'BOMDetailMaster', fn ($r) => ['bom_no' => trim($r['bomnum']), 'sno' => (int) $n($r['sno']), 'part_number' => trim($r['partnum']), 'qty' => $n($r['quantity']), 'part_type' => $s($r['parttype1'], 2),
            'part_name' => $s($r['partname'], 40), 'lead_days' => (int) $n($r['leaddays'])], 'bom_no');
        $load('bom_assembly_cluster_lines', 'BOMClusterDetailMaster', fn ($r) => ['bom_no' => trim($r['bomnum']), 'cluster_no' => trim($r['clname']), 'part_number' => trim($r['partnum']), 'qty' => $n($r['rqty']), 'part_type' => $s($r['parttype'], 2), 'sub_level' => (int) $n($r['csublevelno'] ?? 0),
            'tree_no' => $s($r['tname'], 40), 'lead_days' => (int) $n($r['leaddays'])], 'bom_no');
        $load('str_issue_orders', 'ISSOrder', fn ($r) => ['unit' => $unit, 'iss_no' => trim($r['issnum']), 'order_no' => $s($r['issorderno'], 20), 'serial_no' => $s($r['issserialno'], 40), 'bom_no' => $s($r['issbomnumber'], 20), 'iss_date' => $d($r['issdate']),
            'iss_type' => (int) $n($r['isstype']), 'status' => (int) $n($r['issstatus']), 'completed' => (int) $n($r['issordercompleted']), 'system_generated' => (int) $n($r['sysgen']) === 1, 'part_number' => $s($r['partnum'], 60), 'ord_qty' => $n($r['ordqty']),
            'comp_qty' => $n($r['compqty']), 'due_date' => $d($r['duedate']), 'kit_by_code' => $s($r['plankitreadyempcode'] ?? null, 20), 'kit_on' => $d($r['plankitreadydate'] ?? null), 'created_at' => $now, 'updated_at' => $now], 'iss_no');
        $load('str_issue_order_lines', 'ISSOrderPartDetails', fn ($r) => ['iss_no' => trim($r['issnum']), 'sno' => (int) $n($r['isssno']), 'part_number' => trim($r['partnum']), 'qty_required' => $n($r['qtyreq']), 'qty_issued' => $n($r['qtyiss']),
            'qty_rejected' => $n($r['qtyrej']), 'unit_value' => $n($r['unitvalue'])], 'iss_no');
        $load('mrp_resource_requirements', 'BOMERResourceRequirements', fn ($r) => ['unit' => $unit, 'wo_no' => trim((string) $r['wonum']), 'serial_no' => trim((string) $r['serialnum']), 'part_number' => trim((string) $r['partnum']), 'qty' => $n($r['qty']),
            'received_qty' => $n($r['receivedqty']), 'status' => (int) $n($r['reqstatus']), 'required_on' => $d($r['reqdt']), 'part_type' => $s($r['parttype1'], 2), 'part_name' => $s($r['partname'], 40), 'created_at' => $now, 'updated_at' => $now]);

        return self::SUCCESS;
    }
}

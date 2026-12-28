<?php

namespace Modules\Ppc\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports PPC masters and reference data from CSV exports of the old tables (files named after the tables in {folder}).
 * Rows are matched on their keys, so it is safe to run again. The old PPC transaction tables are empty.
 */
class ImportOldPpc extends Command
{
    protected $signature = 'ppc:import-old {folder}';

    protected $description = 'Import PPC masters and reference data from the old ERP';

    private string $dir;

    public function handle(): int
    {
        $this->dir = rtrim($this->argument('folder'), '/\\');
        $s = fn ($v, int $max = 255) => ($v = trim((string) $v)) === '' || $v === 'NULL' ? null : mb_substr($v, 0, $max);
        $b = fn ($v) => in_array(strtolower(trim((string) $v)), ['true', '1'], true);
        $n = fn ($v) => is_numeric(trim((string) $v)) ? (float) $v : 0.0;
        $i = fn ($v) => is_numeric(trim((string) $v)) ? (int) $v : null;
        $d = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateString();

        $this->load('PPC_Masters_AOType', 'ppc_ao_types', ['code'], fn ($r) => ['code' => $s($r['aotypecode']), 'description' => $s($r['aotypedescription'], 100), 'active' => $b($r['status'])]);
        $this->load('PPC_Master_AOStatus', 'ppc_ao_statuses', ['code'], fn ($r) => ['code' => $s($r['statuscode']), 'description' => $s($r['statusdescription'], 100), 'active' => $b($r['status'])]);
        $this->load('PPC_Master_ColourShade', 'ppc_colour_shades', ['code'], fn ($r) => ['code' => $s($r['colourshadecode']), 'description' => $s($r['colourshade'], 100), 'active' => $b($r['status'])]);
        $this->load('PPC_Master_CalibStatus', 'ppc_calib_statuses', ['code'], fn ($r) => ['code' => $s($r['code']), 'description' => $s($r['calibstatus'], 100)]);
        $this->load('PPC_Master_InstType', 'ppc_inst_types', ['code'], fn ($r) => ['code' => $s($r['code']), 'description' => $s($r['insttype'], 100)]);
        $this->load('BOM_Auto_PlnTestType', 'ppc_test_types', ['code'], fn ($r) => ['code' => $s($r['code']), 'description' => $s($r['description'], 100)]);
        $this->load('BOM_Auto_PlnTestResponsibility', 'ppc_test_responsibilities', ['code'], fn ($r) => ['code' => $s($r['code']), 'description' => $s($r['description'], 100)]);
        $this->load('PlnScope', 'ppc_scopes', ['code'], fn ($r) => ['code' => $s($r['code']), 'description' => $s($r['description'], 100)]);
        $this->load('PPC_Master_ResGroup', 'ppc_res_groups', ['code'], fn ($r) => ['code' => $s($r['code']), 'description' => $s($r['resgroupdesc'], 100), 'test' => $b($r['testflag']), 'fasteners' => $b($r['fastenersflag']), 'others' => $b($r['othersflag'])]);
        $this->load('PPC_Master_ResSubGroup', 'ppc_res_sub_groups', ['group_code', 'code'], fn ($r) => ['group_code' => $s($r['resgroupcode']), 'code' => $s($r['code']), 'description' => $s($r['ressubgroupdesc'], 60)]);
        $this->load('PPC_Masters_Variants', 'ppc_variants', ['ao_type', 'code'], fn ($r) => ['ao_type' => $s($r['aotypecode']), 'code' => $s($r['variantcode']), 'description' => $s($r['variantdescription'], 100), 'active' => $b($r['status'])]);
        $this->load('PPC_Masters_Activity', 'ppc_activities', ['code'], fn ($r) => ['code' => $s($r['activitycode']), 'ao_type' => $s($r['aotypecode']), 'description' => $s($r['activitydescription'], 60), 'variant_code' => $s($r['variantcode']), 'level' => (int) $n($r['levelcode']), 'ref_docs' => $s($r['refdocs'], 40), 'active' => $b($r['status'])]);
        $this->load('PPC_Masters_ActivityLeaddays', 'ppc_activity_leaddays', ['code'], fn ($r) => ['code' => $s($r['activitycode']), 'inch1to4' => $n($r['inch1to4']), 'inch6to14' => $n($r['inch6to14']), 'inch16up' => $n($r['inch16abv']), 'active' => $b($r['status'])]);
        foreach (['actuator' => 'PPC_Master_ActStdtime', 'accessory' => 'PPC_Master_AccStdtime', 'valve' => 'PPC_Master_ValStdtime'] as $kind => $file) {
            $this->load($file, "ppc_std_times_{$kind}", ['code'], function ($r) use ($kind, $s, $b, $i) {
                $row = ['code' => $s($r['activitycode']), 'active' => $b($r['status'])];
                foreach (config("fcc_ppc.std_columns.{$kind}") as $column) {
                    $row[$column] = $i($r[strtolower($column)] ?? null);
                }

                return $row;
            });
        }
        $this->load('PlnTestDescription', 'ppc_test_descriptions', ['code'], fn ($r) => ['code' => $s($r['code']), 'description' => $s($r['description'], 100) ?? '-', 'ref_doc' => $s($r['refdoc'], 60), 'type_code' => $s($r['testtype']), 'responsibility' => $s($r['responsibility']), 'validation' => $b($r['validation']), 'active' => $b($r['active'])]);
        $this->load('PPC_TestResMapping', 'ppc_test_res_maps', ['test_code', 'group_code', 'sub_group_code'], fn ($r) => ['test_code' => $s($r['testcode']), 'group_code' => $s($r['resgroupcode']), 'sub_group_code' => $s($r['ressubgroupcode'])]);
        $this->load('ActuatorParts', 'ppc_actuator_parts', ['part_number'], fn ($r) => ['part_number' => $s($r['partnumber'], 60), 'act_type' => $s($r['acttype'], 10), 'act_size' => $s($r['actsize'], 10), 'travel' => $s($r['travel'], 10)], false);
        $this->load('SerialSpecs', 'ppc_serial_specs', ['serial_no'], fn ($r) => ['serial_no' => $s($r['serialnum'], 40), 'wo_no' => $s($r['orderno'], 30), 'valve_size' => $s(str_replace('"', '', (string) $r['valsize']), 10), 'rating' => $s($r['valverating'], 20), 'model' => $s($r['valvemodelno'], 20), 'description' => $s($r['valvedesc'], 200)], false);
        $this->load('ScheduleDates', 'ppc_schedule_dates', ['serial_no'], fn ($r) => ['serial_no' => $s($r['serialnum'], 40), 'wo_no' => $s($r['wonum'], 30), 'ms4b' => $d($r['ms4b']), 'hydro_days' => (int) $n($r['hydrotest']), 'accessory_days' => (int) $n($r['actfittingstubing']), 'assembly_days' => (int) $n($r['valveassytoinitialaan']), 'ppc_days' => (int) $n($r['ppcms5']), 'shipment_days' => (int) $n($r['shipmentms6'] ?? 0), 'ms6b' => $d($r['ms6b'])], false);

        return self::SUCCESS;
    }

    /** @param list<string> $keys */
    private function load(string $file, string $table, array $keys, callable $map, bool $stamps = true): void
    {
        $rows = 0;
        foreach (CsvReader::rows("{$this->dir}/{$file}.csv") as $r) {
            $row = $map($r);
            if (collect($keys)->contains(fn ($k) => ($row[$k] ?? null) === null)) {
                continue;
            }
            $match = array_intersect_key($row, array_flip($keys));
            $values = array_diff_key($row, $match) + ($stamps ? ['updated_at' => now()] : []);
            DB::table($table)->updateOrInsert($match, $values);
            $rows++;
        }
        $this->info(sprintf('%-32s %6d', $table, $rows));
    }
}

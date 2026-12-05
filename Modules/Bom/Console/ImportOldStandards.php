<?php

namespace Modules\Bom\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Bom\Services\StandardTableService;

/**
 * Imports the standard tables (one CSV per table code, A001.csv ... with A015_sg.csv / A016_sg.csv from the second copy of those two tables),
 * trim material designations (trim.csv, trim_suffix.csv) and the standard cost book (cost.csv). Rows are matched on table and Std no,
 * designation and cost keys, so it is safe to run again.
 */
class ImportOldStandards extends Command
{
    protected $signature = 'bom:import-old-standards {folder}';

    protected $description = 'Import the BOM standard tables, trim material designations and the standard cost book from the old ERP';

    public function handle(StandardTableService $tables): int
    {
        $dir = rtrim($this->argument('folder'), '/\\');
        if (! is_dir($dir)) {
            $this->error("Folder not found: {$dir}");

            return self::FAILURE;
        }
        // Unzipping often leaves the files one folder down (old-std-csv/old-std-csv/...): look there too.
        if (! is_file("{$dir}/trim_suffix.csv") && ($nested = glob("{$dir}/*/trim_suffix.csv"))) {
            $dir = dirname($nested[0]);
            $this->line("Using {$dir}");
        }
        $missing = array_values(array_filter(['trim_suffix.csv', 'trim.csv', 'cost.csv', 'A001.csv'], fn ($f) => ! is_file("{$dir}/{$f}")));
        if ($missing) {
            $found = array_map('basename', array_slice(glob("{$dir}/*") ?: [], 0, 10));
            $this->error("{$dir} does not hold the old standard CSVs (missing: ".implode(', ', $missing).').');
            $this->line('Found there: '.($found ? implode(', ', $found) : 'nothing'));

            return self::FAILURE;
        }
        $s = fn ($v, int $max = 60) => ($v = trim((string) $v)) === '' || strtoupper($v) === 'NULL' ? '' : mb_substr($v, 0, $max);
        $b = fn ($v) => in_array(strtolower(trim((string) $v)), ['true', '1'], true);
        $t = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateTimeString();
        $canon = fn (string $c) => preg_replace('/[^a-z0-9]/', '', $c);

        $count = 0;
        foreach ($tables->definitions() as $code => $def) {
            // Old column (lower case, no punctuation) => parameter key: ValveSize / Valvesize / Valsize all give valve_size.
            $paramFor = [];
            foreach (array_keys($def['params']) as $k) {
                $paramFor[$canon($k)] = $k;
            }
            $paramFor += ['valsize' => 'valve_size', 'lncsnc' => 'snc_lnc', 'matcode' => 'mat_code'];
            $files = array_filter(["{$dir}/{$code}.csv", "{$dir}/{$code}_sg.csv"], 'is_file');
            $offset = 0;
            foreach ($files as $i => $file) {
                foreach (CsvReader::rows($file) as $r) {
                    $params = array_fill_keys(array_keys($def['params']), '');
                    foreach ($r as $col => $v) {
                        if (isset($paramFor[$canon($col)])) {
                            $params[$paramFor[$canon($col)]] = $s($v);
                        }
                    }
                    $parts = [];
                    foreach ($def['parts'] as $field => [, $qtyField]) {
                        $partCode = $s($r[$field] ?? '');
                        if ($partCode !== '') {
                            $parts[$field] = ['code' => $partCode, 'qty' => $qtyField !== null && is_numeric($r[$qtyField] ?? '') ? (float) $r[$qtyField] : null];
                        }
                    }
                    // The second copy of a table is numbered after the first so the Std numbers never meet.
                    $stdNo = (int) ($r['stdno'] ?? 0) + $offset;
                    DB::table('bom_std_rows')->updateOrInsert(['table_code' => $code, 'std_no' => $stdNo], [
                        'category' => (int) ($r['partcategory'] ?? 0), 'part_status' => (int) ($r['partstatus'] ?? 1) ?: 1, 'temp_flag' => $b($r['tempflag'] ?? ''),
                        'params' => json_encode($params), 'parts' => json_encode($parts), 'signature' => $tables->signature($code, $params),
                        'remarks' => $s($r['remarks'] ?? '', 500) ?: null, 'created_by_code' => $s($r['createdby'] ?? '', 20) ?: null,
                        'created_at' => $t($r['createddt'] ?? '') ?? now(), 'updated_at' => $t($r['createddt'] ?? '') ?? now()]);
                    $count++;
                }
                $offset = 100000;
            }
        }

        DB::table('bom_trim_suffixes')->delete();
        foreach (CsvReader::rows("{$dir}/trim_suffix.csv") as $r) {
            DB::table('bom_trim_suffixes')->insert(['id' => (int) $r['sno'], 'suffix' => $s($r['suffix'], 5), 'nace' => $b($r['nace']), 'soft_seat' => $b($r['softseat']),
                'firesafe' => $b($r['firesafe']), 'laminated' => trim((string) $r['laminated']) === '' ? null : $b($r['laminated'])]);
        }
        $trims = 0;
        foreach (CsvReader::rows("{$dir}/trim.csv") as $r) {
            $designation = $s($r['trimdesignation'], 30);
            if ($designation === '') {
                continue;
            }
            $components = [];
            foreach (config('fcc_bom_trim.components') as $group) {
                foreach ($group as $k => [, $old]) {
                    if (($v = $s($r[strtolower($old)] ?? '')) !== '' && strtoupper($v) !== 'NA') {
                        $components[$k] = $v;
                    }
                }
            }
            $materials = [];
            foreach (config('fcc_bom_trim.materials') as $k => [, $old]) {
                if (($v = $s($r[strtolower($old)] ?? '', 20)) !== '') {
                    $materials[$k] = $v;
                }
            }
            DB::table('bom_trim_designations')->updateOrInsert(['designation' => $designation], ['std_spl' => (int) $r['stdspl'], 'product_series' => $s($r['productseries'], 4),
                'construction' => $s($r['construction'], 10) ?: null, 'trim_type' => $s($r['trimtype'], 10) ?: null, 'plug_moc' => $s($r['plugmoc'], 10) ?: null,
                'logic_no' => $s($r['logicno'], 10), 'suffix' => $s($r['suffix'], 6) ?: null, 'plug_stem_con' => $s($r['plugstemcon'], 10) ?: null,
                'nace' => $b($r['nace']), 'soft_seat' => $b($r['softseatchk']), 'firesafe' => $b($r['firesafe']), 'laminated' => $b($r['laminated']),
                'matl_form_combination' => $s($r['matlformcombination'], 10) ?: null, 'materials' => json_encode($materials), 'components' => json_encode($components),
                'ga_num' => $s($r['ganum'], 20) ?: null, 'part_status' => (int) $r['partstatus'] ?: 1, 'remarks' => $s($r['remarks'], 500) ?: null,
                'spl_remarks' => ($v = $s($r['splremarks'], 500)) === '' || strtoupper($v) === 'NA' ? null : $v, 'old_sno' => (int) $r['sno'] ?: null,
                'created_by_code' => $s($r['entrybycode'], 20) ?: null, 'entered_on' => ($d = $t($r['dateofentry'])) ? substr($d, 0, 10) : null, 'created_at' => now(), 'updated_at' => now()]);
            $trims++;
        }
        $costs = 0;
        foreach (CsvReader::rows("{$dir}/cost.csv") as $r) {
            $key = ['valve_size' => $s($r['valvesize'], 10), 'rating' => $s($r['class'], 20), 'seat_bore' => $s($r['seatbore'], 10), 'trim_type' => $s($r['trimtype'], 30),
                'balancing' => $s($r['balancing'], 30), 'body_style' => $s($r['bodystyle'], 30)];
            $cost = fn ($v) => is_numeric(trim((string) $v)) ? (float) $v : null;
            DB::table('bom_std_costs')->updateOrInsert($key, ['cost_wcb' => $cost($r['wcb']), 'cost_cf8m' => $cost($r['cf8m']), 'cost_lcb' => $cost($r['lcb']), 'cost_a4' => $cost($r['4a']),
                'cost_a6' => $cost($r['6a']), 'created_by_code' => $s($r['createdby'], 20) ?: null, 'updated_by_code' => $s($r['lastmodifiedby'], 20) ?: null,
                'created_at' => $t($r['createddt']) ?? now(), 'updated_at' => $t($r['lastmodifieddt']) ?? $t($r['createddt']) ?? now()]);
            $costs++;
        }
        $this->info("{$count} standard table rows, {$trims} trim designations, {$costs} cost book rows.");

        return self::SUCCESS;
    }
}

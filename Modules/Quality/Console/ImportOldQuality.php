<?php

namespace Modules\Quality\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports GAN data from CSV exports of the old tables in {folder}: QCstatusoption, GRNQCDelayreason, grnqadetails,
 * GRNQCstatus, GRNRegister, GRNQuarantineremarks. Run stores:import-old first. Safe to run again.
 */
class ImportOldQuality extends Command
{
    protected $signature = 'quality:import-old {folder}';

    protected $description = 'Import Goods Acceptance Note data from the old ERP';

    public function handle(): int
    {
        $dir = rtrim($this->argument('folder'), '/\\');
        $now = now();
        $s = fn ($v, int $max = 255) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);
        $d = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateString();
        $n = fn ($v) => is_numeric(trim((string) $v)) ? (float) $v : 0.0;
        $yes = fn ($v) => strtolower(trim((string) $v)) === 'true' || trim((string) $v) === '1';

        foreach (CsvReader::rows("{$dir}/QCstatusoption.csv") as $o) {
            DB::table('qc_status_options')->updateOrInsert(['id' => (int) $o['qcstatusoptid']], ['name' => $s($o['qcstatus'], 50) ?? '', 'for_grn' => $yes($o['grn'])]);
        }
        foreach (CsvReader::rows("{$dir}/GRNQCDelayreason.csv") as $r) {
            $values = array_values($r);
            DB::table('qc_delay_reasons')->updateOrInsert(['id' => (int) $values[0]], ['name' => $s($values[1], 100) ?? '']);
        }

        $grns = DB::table('str_grns')->pluck('id', 'grn_no');
        DB::table('qc_inspections')->delete();
        $rows = [];
        foreach (CsvReader::rows("{$dir}/grnqadetails.csv") as $q) {
            $id = $grns[trim($q['grnum'])] ?? null;
            if ($id === null) {
                continue;
            }
            $quarAcc = $n($q['grqtyquaracc']);
            $cond = $n($q['condacc']);
            $rows[] = ['grn_id' => $id, 'line_no' => (int) $n($q['grsno']), 'inspected_on' => $d($q['grqadate']), 'inspected_by_code' => $s($q['qaempcode'], 20), 'qty_accepted' => max(0, $n($q['grqtyaccept']) - $quarAcc - $cond),
                'qty_quarantine' => $n($q['grqtyquar']), 'qty_quarantine_accepted' => $quarAcc, 'qty_conditional' => $cond, 'qty_rework' => $n($q['reworkq']), 'qty_rejected' => $n($q['grqtyreject']),
                'qty_scrap' => $n($q['scrapq']), 'qty_nrdc' => $n($q['nrdcqty']), 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('qc_inspections')->insert($chunk);
        }

        $issues = array_keys(config('fcc_quality.issues'));
        DB::table('qc_status_entries')->delete();
        $entries = 0;
        foreach (CsvReader::rows("{$dir}/GRNQCstatus.csv") as $e) {
            $id = $grns[trim($e['grnum'])] ?? null;
            if ($id !== null) {
                DB::table('qc_status_entries')->insert(['grn_id' => $id, 'line_no' => (int) $n($e['posno']), 'sno' => (int) $n($e['sno']), 'batch_no' => $s($e['castingnumber'], 40), 'option_id' => (int) $n($e['qcstatusoptid']) ?: null,
                    'qty' => $n($e['qty']) ?: 1, 'issues' => json_encode(array_values(array_filter($issues, fn ($k) => $yes($e[$k] ?? '')))), 'created_at' => $now, 'updated_at' => $now]);
                $entries++;
            }
        }

        DB::table('qc_register_entries')->delete();
        $register = [];
        foreach (CsvReader::rows("{$dir}/GRNRegister.csv") as $r) {
            $register[] = ['grn_no' => trim($r['grnum']), 'line_no' => (int) $n($r['posno']), 'sno' => (int) $n($r['sno']), 'casting_no' => $s($r['castingnumber'], 40), 'heat_no' => $s($r['heatnumber'], 40), 'mpi_lpi' => $s($r['mpilpi'], 60),
                'rt' => $s($r['rt'], 60), 'rt_film_box' => $s($r['rtfilmboxnumber'], 60), 'ut' => $s($r['ut'], 60), 'others' => $s($r['others'], 60), 'pmi' => $s($r['pmi'], 60), 'sample' => $s($r['sample'], 60), 'reviewed_by' => $s($r['reviewedby'], 60),
                'pmi_date' => $d($r['pmidate']), 'qa_remarks' => $s($r['qaremarks'], 500), 'accepted' => is_numeric(trim($r['qaremarksaccnotacc'])) ? (int) $r['qaremarksaccnotacc'] : null];
        }
        foreach (array_chunk($register, 500) as $chunk) {
            DB::table('qc_register_entries')->insert($chunk);
        }

        foreach (CsvReader::rows("{$dir}/GRNQuarantineremarks.csv") as $r) {
            DB::table('str_grns')->where('grn_no', trim($r['grnum']))->update(['quarantine_remarks' => $s($r['quarremarks'], 500)]);
        }
        $this->info(count($rows)." inspections, {$entries} QC status entries, ".count($register).' register rows');

        return self::SUCCESS;
    }
}

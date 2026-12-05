<?php

namespace Modules\Bom\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports engineering changes from CSV exports of the old tables: ECOdocRequestMaster, ECOdocMaster, ECOdocPartMatPNdetailsMaster,
 * ECOChangeMgmtMaster, ECOdocPartnumdetailsMaster and DAR. Rows are matched on their numbers, so it is safe to run again.
 */
class ImportOldEco extends Command
{
    protected $signature = 'bom:import-old-eco {folder} {--unit=1}';

    protected $description = 'Import ECRs, ECOs, change management and DARs from the old ERP';

    public function handle(): int
    {
        $dir = rtrim($this->argument('folder'), '/\\');
        $s = fn ($v, int $max = 60) => ($v = trim((string) $v)) === '' || $v === 'NULL' ? null : mb_substr($v, 0, $max);
        $d = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateString();
        $t = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateTimeString();
        $b = fn ($v) => ($v = strtolower(trim((string) $v))) === '' ? null : in_array($v, ['true', '1'], true);
        $n = fn ($v) => is_numeric(trim((string) $v)) ? (float) $v : null;

        $count = 0;
        foreach (CsvReader::rows("{$dir}/ECOdocRequestMaster.csv") as $r) {
            $no = $s($r['econumber'], 15);
            if ($no === null) {
                continue;
            }
            DB::table('bom_ecos')->updateOrInsert(['eco_no' => $no], ['eco_type' => $s($r['ecotype'], 1) ?? 'A', 'doc_type' => (int) $n($r['doctype']) ?: null, 'part_reference' => $s($r['partreference']),
                'doc_no' => $s($r['docno']), 'issue_no' => (int) $n($r['issueno']), 'request_text' => $s($r['changedescription'], 500) ?? '-', 'interchangeable' => $b($r['ensureinterchangeability']),
                'requested_by_code' => $s($r['createdby'], 20), 'requested_on' => $d($r['createddt']) ?? now()->toDateString(),
                'decided_by_code' => $s($r['acceptedby'], 20) ?? $s($r['rejectedby'], 20), 'accepted_on' => $d($r['accepteddt']), 'rejected_on' => $d($r['rejecteddt']),
                'rejection_reason' => (int) $n($r['reasonforrejections']) ?: null, 'updated_at' => now()]);
            $count++;
        }
        $ecos = 0;
        foreach (CsvReader::rows("{$dir}/ECOdocMaster.csv") as $r) {
            $ecos += DB::table('bom_ecos')->where('eco_no', trim($r['econumber']))->update(['change_category' => (int) $n($r['changecategory']) ?: null, 'change_text' => $s($r['changedescription'], 500),
                'impact_supplied' => $b($r['impactonsuppliedparts']), 'customer_approval' => $b($r['customerapproval']), 'impact_top_part' => $b($r['impactontoppart']),
                'inventory_value' => $n($r['originalinventoryvalue']), 'rework_cost' => $n($r['additionalreworkcost']), 'scrap_value' => $n($r['scrapvalue']),
                'eco_by_code' => $s($r['createdby'], 20), 'eco_at' => $t($r['createddt']), 'issued' => (bool) $b($r['issueforapproval']),
                'returned_by_code' => $b($r['returnforcorrection']) ? $s($r['correctedby'], 20) : null, 'returned_at' => $b($r['returnforcorrection']) ? $t($r['correcteddt']) : null,
                'approved_by_code' => $b($r['approved']) ? $s($r['approvedby'], 20) : null, 'approved_at' => $b($r['approved']) ? $t($r['approveddt']) : null,
                'verified_by_code' => $s($r['verifiedby'], 20), 'verified_at' => $t($r['verifieddt']), 'verification_remarks' => $s($r['verificationremarks'], 300), 'implemented' => $b($r['verifiedstatus']),
                'short_closed_by_code' => $s($r['shortclosedby'], 20), 'short_closed_at' => $t($r['shortcloseddt']), 'updated_at' => now()]);
        }
        $codes = 0;
        foreach (CsvReader::rows("{$dir}/ECOdocPartMatPNdetailsMaster.csv") as $r) {
            $no = trim($r['econumber']);
            $code = $s($r['partcodematcodepn']);
            if ($code !== null && DB::table('bom_ecos')->where('eco_no', $no)->exists()) {
                $desc = DB::table('bom_part_codes')->where('part_code', $code)->value('description') ?? DB::table('bom_material_codes')->where('mat_code', $code)->value('description');
                DB::table('bom_eco_codes')->updateOrInsert(['eco_no' => $no, 'code' => $code], ['description' => $desc ? mb_substr($desc, 0, 200) : null, 'shipped_recall' => (bool) $b($r['shippedrecall'])]);
                $codes++;
            }
        }
        foreach (CsvReader::rows("{$dir}/ECOChangeMgmtMaster.csv") as $r) {
            DB::table('bom_ecos')->where('eco_no', trim($r['econumber']))->update(['cm_by_code' => $s($r['createdby'], 20), 'cm_issued' => (bool) $b($r['issueforapproval']),
                'cm_approved_by_code' => $b($r['approved']) ? $s($r['approvedby'], 20) : null, 'cm_approved_at' => $b($r['approved']) ? $t($r['approveddt']) : null]);
        }
        $dispositions = 0;
        foreach (CsvReader::rows("{$dir}/ECOdocPartnumdetailsMaster.csv") as $r) {
            $values = [];
            foreach (['uo' => ['underorderqty', 'underorderaction'], 'ui' => ['underinspectionqty', 'underinspectionaction'], 'stock' => ['instockqty', 'instockaction'], 'wip' => ['wipqty', 'wipaction'], 'fg' => ['fgqty', 'fgaction']] as $stage => [$q, $a]) {
                $values["{$stage}_qty"] = (float) $n($r[$q]);
                $values["{$stage}_action"] = (int) $n($r[$a]) ?: null;
            }
            DB::table('bom_eco_dispositions')->updateOrInsert(['eco_no' => trim($r['econumber']), 'part_number' => trim($r['partnumber'])], $values);
            $dispositions++;
        }
        $dars = 0;
        foreach (CsvReader::rows("{$dir}/DAR.csv") as $r) {
            $no = $s($r['darnumber'], 15);
            if ($no === null) {
                continue;
            }
            DB::table('bom_dars')->updateOrInsert(['dar_no' => $no], ['unit' => (int) $this->option('unit'), 'dar_date' => $d($r['dardate']) ?? now()->toDateString(), 'po_no' => $s($r['ponumber'], 20) ?? '-',
                'part_number' => $s($r['partnum']) ?? '-', 'trace_no' => $s($r['tracenum']), 'qty' => (float) $n($r['devqty']), 'ncr_no' => $s($r['ncrnum'], 30), 'grn_ref' => $s($r['sgreference'], 20),
                'deviation' => $s($r['devspc'], 500) ?? '-', 'submitted_by_code' => $s($r['submitbyempcode'], 20),
                'approved1' => $b($r['approved']), 'approved1_by_code' => $s($r['approvebyempcode'], 20), 'approved1_on' => $d($r['approvedate']), 'remarks1' => $s($r['approveremarks'], 300),
                'approved2' => $b($r['approved1']), 'approved2_by_code' => $s($r['approvebyempcode1'], 20), 'approved2_on' => $d($r['approvedate1']), 'remarks2' => $s($r['approveremarks1'], 300), 'updated_at' => now()]);
            $dars++;
        }
        $this->info("{$count} requests, {$ecos} ECOs, {$codes} codes, {$dispositions} disposition rows, {$dars} DARs.");

        return self::SUCCESS;
    }
}

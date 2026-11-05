<?php

namespace Modules\Bom\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports the reference document masters from CSV exports of BOMDocumentMaster, BOMDocumentMasterhistory and
 * BOMDocumentSupplDocsMaster (files of those names in {folder}). Matched on document (and issue), so safe to run again.
 *   php artisan bom:import-documents path/to/export
 */
class ImportDocuments extends Command
{
    protected $signature = 'bom:import-documents {folder : Folder holding BOMDocumentMaster.csv, BOMDocumentMasterhistory.csv, BOMDocumentSupplDocsMaster.csv}';

    protected $description = 'Import BOM reference documents, their issue history and supplements from the old ERP';

    public function handle(): int
    {
        $dir = rtrim($this->argument('folder'), '/\\');
        $date = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900-01-01') ? null : Carbon::parse($v)->toDateTimeString();
        $text = fn ($v, int $max) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);

        $n = 0;
        foreach (CsvReader::rows("{$dir}/BOMDocumentMaster.csv") as $r) {
            if (($ref = $text($r['refdocument'] ?? null, 50)) === null) {
                continue;
            }
            DB::table('bom_documents')->updateOrInsert(['ref_document' => $ref], [
                'issue_no' => (int) ($r['issueno'] ?? 0), 'description' => $text($r['description'] ?? null, 150), 'status' => (int) ($r['refdocstatus'] ?? 0),
                'available_on' => $date($r['docavailabledt'] ?? null), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $n++;
        }
        $this->info("{$n} documents.");

        $n = 0;
        foreach (CsvReader::rows("{$dir}/BOMDocumentMasterhistory.csv") as $r) {
            if (($ref = $text($r['refdocument'] ?? null, 50)) === null) {
                continue;
            }
            DB::table('bom_document_revisions')->updateOrInsert(['ref_document' => $ref, 'issue_no' => (int) ($r['issueno'] ?? 0)], ['revised_on' => $date($r['revisiondate'] ?? null)]);
            $n++;
        }
        $this->info("{$n} issue revisions.");

        $n = 0;
        foreach (CsvReader::rows("{$dir}/BOMDocumentSupplDocsMaster.csv") as $r) {
            $ref = $text($r['refdocument'] ?? null, 50);
            $supplement = $text($r['suppldocs'] ?? null, 50);
            if ($ref !== null && $supplement !== null) {
                DB::table('bom_document_supplements')->updateOrInsert(['ref_document' => $ref, 'supplement' => $supplement]);
                $n++;
            }
        }
        $this->info("{$n} supplements.");

        return self::SUCCESS;
    }
}

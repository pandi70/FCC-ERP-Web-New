<?php

namespace Modules\Bom\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Which reference documents go with a part number, and which issue of each was in force on a date
 * (desktop PO print, Annexure-2, and its SQL function dbo.Document_Master).
 */
class DocumentSchedule
{
    /**
     * Documents of a part number, in print order: the part code's reference and additional documents,
     * the material code's, the batch (TPI) code's, then the supplements of those documents.
     *
     * @return list<string>
     */
    public function documentsFor(string $partNumber): array
    {
        $pn = DB::table('bom_part_numbers')->where('part_number', $partNumber)->first(['part_code', 'mat_code', 'batch_code', 'tpi_code']);
        if ($pn === null) {
            return [];
        }
        $docs = [];
        $code = DB::table('bom_part_codes')->where('part_code', $pn->part_code)->first(['ref_document', 'extra']);
        if ($code) {
            $docs[] = $code->ref_document;
            $docs[] = data_get(json_decode((string) $code->extra, true), 'PartCodeMaster.addrefdocument');
        }
        $material = DB::table('bom_material_codes')->where('mat_code', $pn->mat_code)->first(['ref_docs', 'extra']);
        if ($material) {
            $docs[] = $material->ref_docs;
            $docs[] = data_get(json_decode((string) $material->extra, true), 'MaterialCodeMaster.addrefdoc');
        }
        $batch = $pn->tpi_code ?: $pn->batch_code;
        if ($batch) {
            $docs[] = DB::table('bom_batch_codes')->where('batch_code', $batch)->value('ref_docs');
        }
        $docs = array_values(array_unique(array_filter(array_map(fn ($d) => trim((string) $d), $docs), fn ($d) => $d !== '' && $d !== '0')));
        $supplements = DB::table('bom_document_supplements')->whereIn('ref_document', $docs)->orderBy('id')->pluck('supplement')->all();

        return array_values(array_unique([...$docs, ...array_filter(array_map('trim', $supplements))]));
    }

    /**
     * Issue of a document in force at the end of $date, with its description; issue null when none was released by then.
     *
     * @return array{ref: string, issue: int|null, description: string}
     */
    public function issueOn(string $ref, Carbon $date): array
    {
        $doc = DB::table('bom_documents')->where('ref_document', $ref)->first();
        if ($doc === null) {
            return ['ref' => $ref, 'issue' => null, 'description' => ''];
        }
        $revisions = DB::table('bom_document_revisions')->where('ref_document', $ref)->whereNotNull('revised_on')->orderBy('issue_no')->get(['issue_no', 'revised_on']);
        $candidates = []; // [issue, in force from]
        if ($doc->status > 0 && $doc->available_on) {
            $candidates[] = [$revisions->isEmpty() ? (int) $doc->issue_no : (int) $revisions->min('issue_no'), $doc->available_on];
        }
        $byIssue = $revisions->keyBy('issue_no');
        foreach ($revisions as $rev) {
            if (isset($byIssue[$rev->issue_no - 1])) {
                $candidates[] = [(int) $rev->issue_no, $byIssue[$rev->issue_no - 1]->revised_on]; // issue N in force once N-1 was revised
            }
        }
        if ($revisions->isNotEmpty()) {
            $candidates[] = [(int) $doc->issue_no, $revisions->max('revised_on')];
        }
        $until = $date->copy()->endOfDay();
        $issues = array_map(fn ($c) => $c[0], array_filter($candidates, fn ($c) => Carbon::parse($c[1])->lte($until)));

        return ['ref' => $ref, 'issue' => $issues === [] ? null : max($issues), 'description' => (string) $doc->description];
    }
}

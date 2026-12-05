<?php

namespace Modules\Bom\Services;

use App\Models\User;
use App\Support\NumberingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Engineering change (desktop ECR, ECOdocument, ECOdocumentPage2). A request on a document is accepted or rejected; the ECO
 * that follows lists the codes the document governs and is issued for approval. Approval raises the document's issue number
 * and the codes that follow it. Change management decides what to do with stock already in the pipeline.
 */
class EcoService
{
    public const STATUSES = ['requested' => 'Request raised', 'rejected' => 'Rejected', 'accepted' => 'Accepted', 'draft' => 'ECO in preparation', 'approval' => 'For approval',
        'approved' => 'Approved', 'short_closed' => 'Short-closed', 'verified' => 'Verified'];

    public function __construct(private NumberingService $numbers) {}

    public function find(string $ecoNo): object
    {
        return DB::table('bom_ecos')->where('eco_no', $ecoNo)->first() ?? abort(404);
    }

    public static function status(object $e): string
    {
        return match (true) {
            $e->rejected_on !== null => 'rejected',
            $e->accepted_on === null => 'requested',
            $e->short_closed_at !== null => 'short_closed',
            $e->verified_at !== null => 'verified',
            $e->approved_at !== null => 'approved',
            (bool) $e->issued => 'approval',
            $e->eco_at !== null => 'draft',
            default => 'accepted',
        };
    }

    /** ECO + year + type + 4 digits, e.g. ECO26A0001. */
    private function number(string $type): string
    {
        $yy = now()->subMonths(3)->format('y');
        $prefix = "ECO{$yy}{$type}";
        $used = DB::table('bom_ecos')->where('eco_no', 'like', "{$prefix}%")->pluck('eco_no')->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0;
        $this->numbers->ensure("eco.{$yy}.{$type}", 0, $used + 1, 4, $prefix);

        return $this->numbers->next("eco.{$yy}.{$type}");
    }

    /** Desktop ECR: one open request per document and issue number, on a document that has been issued. @param array<string, mixed> $v */
    public function request(array $v, User $by): object
    {
        $type = (string) ($v['eco_type'] ?? 'A');
        if (! isset(config('fcc_bom_eco.types')[$type])) {
            throw ValidationException::withMessages(['request.eco_type' => 'ECO type is not empty.']);
        }
        $docType = (int) ($v['doc_type'] ?? 0);
        if (! isset(config('fcc_bom_eco.doc_types')[$docType])) {
            throw ValidationException::withMessages(['request.doc_type' => 'Document type is not empty.']);
        }
        $docNo = trim((string) ($v['doc_no'] ?? ''));
        $doc = $docNo === '' ? null : DB::table('bom_documents')->where('ref_document', $docNo)->first();
        if ($doc === null) {
            throw ValidationException::withMessages(['request.doc_no' => $docNo === '' ? 'Document is not empty.' : 'Document is not available.']);
        }
        if ((int) $doc->issue_no === 0 && (int) $doc->status !== 1) {
            throw ValidationException::withMessages(['request.doc_no' => 'Document - Issue Number is 0. ECO cannot be raised.']);
        }
        $part = trim((string) ($v['part_reference'] ?? ''));
        if (in_array($docType, [2, 3], true) && $part === '') {
            throw ValidationException::withMessages(['request.part_reference' => ($docType === 2 ? 'Part code' : 'Material code').' is not empty.']);
        }
        $text = trim((string) ($v['request_text'] ?? ''));
        if ($text === '') {
            throw ValidationException::withMessages(['request.request_text' => 'Change description is not empty.']);
        }
        if (DB::table('bom_ecos')->where('doc_no', $docNo)->where('issue_no', $doc->issue_no)->whereNull('rejected_on')->exists()) {
            throw ValidationException::withMessages(['request.doc_no' => 'ECR is already raised for the selected Document and Issue No.']);
        }

        return DB::transaction(function () use ($type, $docType, $docNo, $doc, $part, $text, $by) {
            $no = $this->number($type);
            DB::table('bom_ecos')->insert(['eco_no' => $no, 'eco_type' => $type, 'doc_type' => $docType, 'part_reference' => $part ?: null, 'doc_no' => $docNo, 'issue_no' => (int) $doc->issue_no,
                'request_text' => mb_substr($text, 0, 500), 'requested_by_code' => $this->code($by), 'requested_on' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

            return $this->find($no);
        });
    }

    /** Desktop ECR approval: accepting needs interchangeability ensured; rejecting needs a reason. */
    public function decide(string $ecoNo, bool $accept, ?bool $interchangeable, ?int $reason, User $by): void
    {
        $e = $this->find($ecoNo);
        if (self::status($e) !== 'requested') {
            throw ValidationException::withMessages(['eco' => 'This request is already decided.']);
        }
        if ($accept) {
            if ($interchangeable === null) {
                throw ValidationException::withMessages(['interchangeable' => 'Kindly choose the interchangeability option.']);
            }
            if (! $interchangeable) {
                throw ValidationException::withMessages(['interchangeable' => 'A change that does not ensure interchangeability cannot be accepted.']);
            }
            $values = ['accepted_on' => now()->toDateString()];
        } else {
            if ($reason === null || ! isset(config('fcc_bom_eco.rejection_reasons')[$reason])) {
                throw ValidationException::withMessages(['reason' => 'Rejection reason is not empty.']);
            }
            $values = ['rejected_on' => now()->toDateString(), 'rejection_reason' => $reason];
        }
        $this->update($ecoNo, $values + ['interchangeable' => $interchangeable, 'decided_by_code' => $this->code($by)]);
    }

    /** Codes the document governs: part codes of a drawing, material codes of a PTS, material codes made by a PSR or PSP batch code. @return Collection<int, object> */
    public function documentCodes(string $ecoNo): Collection
    {
        $e = $this->find($ecoNo);

        return match (config('fcc_bom_eco.doc_types')[(int) $e->doc_type][1] ?? null) {
            'pc' => DB::table('bom_part_codes')->where('ref_document', $e->doc_no)->orderBy('part_code')->get(['part_code as code', 'description']),
            'mc' => DB::table('bom_material_codes')->where('ref_docs', $e->doc_no)->orderBy('mat_code')->get(['mat_code as code', 'description']),
            'bc' => DB::table('bom_part_numbers as p')->join('bom_batch_codes as b', 'b.batch_code', '=', 'p.batch_code')->join('bom_material_codes as m', 'm.mat_code', '=', 'p.mat_code')
                ->where('b.ref_docs', $e->doc_no)->distinct()->orderBy('p.mat_code')->get(['p.mat_code as code', 'm.description']),
            default => collect(),
        };
    }

    /**
     * Desktop ECOdocument: the change itself and the codes it touches, with any shipped part to recall.
     *
     * @param  array<string, mixed>  $h
     * @param  array<string, bool>  $recall  code => shipped recall
     */
    public function saveEco(string $ecoNo, array $h, array $recall, User $by): void
    {
        $e = $this->find($ecoNo);
        if (! in_array(self::status($e), ['accepted', 'draft'], true)) {
            throw ValidationException::withMessages(['eco' => 'Only an accepted request not yet issued for approval can be edited.']);
        }
        $text = trim((string) ($h['change_text'] ?? ''));
        if ($text === '') {
            throw ValidationException::withMessages(['eco.change_text' => 'Kindly fill Change description.']);
        }
        if (! isset(config('fcc_bom_eco.change_categories')[(int) ($h['change_category'] ?? 0)])) {
            throw ValidationException::withMessages(['eco.change_category' => 'Kindly fill Change Category.']);
        }
        foreach (['customer_approval' => 'Kindly choose Customer Approval required / Not required.', 'impact_supplied' => 'Kindly choose Impact on supplied parts.'] as $field => $message) {
            if (! in_array($h[$field] ?? null, ['1', '0', 1, 0, true, false], true)) {
                throw ValidationException::withMessages(["eco.{$field}" => $message]);
            }
        }
        $codes = $this->documentCodes($ecoNo);
        $flag = fn ($v) => in_array($v, ['1', 1, true], true) ? true : (in_array($v, ['0', 0, false], true) ? false : null);
        $money = fn ($v) => is_numeric($v) ? round((float) $v, 2) : null;
        DB::transaction(function () use ($ecoNo, $e, $h, $text, $flag, $money, $codes, $recall, $by) {
            $this->update($ecoNo, ['change_text' => mb_substr($text, 0, 500), 'change_category' => (int) $h['change_category'], 'customer_approval' => $flag($h['customer_approval']), 'impact_supplied' => $flag($h['impact_supplied']),
                'impact_top_part' => $flag($h['impact_top_part'] ?? null), 'inventory_value' => $money($h['inventory_value'] ?? null), 'rework_cost' => $money($h['rework_cost'] ?? null), 'scrap_value' => $money($h['scrap_value'] ?? null),
                'eco_by_code' => $e->eco_by_code ?? $this->code($by), 'eco_at' => $e->eco_at ?? now(), 'returned_by_code' => null, 'returned_at' => null]);
            DB::table('bom_eco_codes')->where('eco_no', $ecoNo)->delete();
            foreach ($codes as $c) {
                DB::table('bom_eco_codes')->insert(['eco_no' => $ecoNo, 'code' => $c->code, 'description' => mb_substr((string) $c->description, 0, 200), 'shipped_recall' => (bool) ($recall[$c->code] ?? false)]);
            }
        });
    }

    public function issue(string $ecoNo): void
    {
        $this->mustBe($ecoNo, 'draft', 'Save the ECO before issuing it for approval.');
        $this->update($ecoNo, ['issued' => true]);
    }

    public function returnForCorrection(string $ecoNo, User $by): void
    {
        $this->mustBe($ecoNo, 'approval', 'Only an ECO issued for approval can be returned.');
        $this->update($ecoNo, ['issued' => false, 'returned_by_code' => $this->code($by), 'returned_at' => now()]);
    }

    /** The document moves to its next issue, and the codes that follow it with it. The one who prepared the ECO cannot approve it. */
    public function approve(string $ecoNo, User $by): void
    {
        $e = $this->mustBe($ecoNo, 'approval', 'Only an ECO issued for approval can be approved.');
        if ($e->eco_by_code === $this->code($by)) {
            throw ValidationException::withMessages(['eco' => 'Same user cannot approve the ECO.']);
        }
        $doc = DB::table('bom_documents')->where('ref_document', $e->doc_no)->first();
        DB::transaction(function () use ($e, $ecoNo, $doc, $by) {
            $issue = null;
            if ($doc !== null) {
                $issue = (int) $doc->issue_no + 1;
                DB::table('bom_document_revisions')->insert(['ref_document' => $doc->ref_document, 'issue_no' => (int) $doc->issue_no, 'revised_on' => now()->toDateString()]);
                DB::table('bom_documents')->where('id', $doc->id)->update(['issue_no' => $issue, 'updated_at' => now()]);
                DB::table('bom_part_codes')->where('ref_document', $e->doc_no)->update(['issue_no' => $issue]);
                DB::table('bom_material_codes')->where('ref_docs', $e->doc_no)->update(['issue_no' => $issue]);
                DB::table('bom_batch_codes')->where('ref_docs', $e->doc_no)->update(['issue_no' => $issue]);
            }
            $this->update($ecoNo, ['approved_by_code' => $this->code($by), 'approved_at' => now(), 'new_issue_no' => $issue]);
        });
    }

    public function shortClose(string $ecoNo, User $by): void
    {
        $e = $this->find($ecoNo);
        if (! in_array(self::status($e), ['accepted', 'draft', 'approval'], true)) {
            throw ValidationException::withMessages(['eco' => 'Only an open ECO can be short-closed.']);
        }
        $this->update($ecoNo, ['short_closed_by_code' => $this->code($by), 'short_closed_at' => now()]);
    }

    /** Desktop checking / verification after approval. */
    public function verify(string $ecoNo, string $remarks, ?bool $implemented, User $by): void
    {
        $this->mustBe($ecoNo, 'approved', 'Only an approved ECO can be verified.');
        if (trim($remarks) === '') {
            throw ValidationException::withMessages(['verify.remarks' => 'Verification remarks is empty.']);
        }
        if ($implemented === null) {
            throw ValidationException::withMessages(['verify.implemented' => 'Kindly choose implementation status.']);
        }
        $this->update($ecoNo, ['verified_by_code' => $this->code($by), 'verified_at' => now(), 'verification_remarks' => mb_substr(trim($remarks), 0, 300), 'implemented' => $implemented]);
    }

    /** Part numbers made from the ECO's codes, with what is under order, under inspection, in stock and in work. @return Collection<int, array<string, mixed>> */
    public function pipeline(string $ecoNo, int $unit): Collection
    {
        $codes = DB::table('bom_eco_codes')->where('eco_no', $ecoNo)->pluck('code')->all();
        $parts = DB::table('bom_part_numbers')->where(fn ($q) => $q->whereIn('part_code', $codes)->orWhereIn('mat_code', $codes))->pluck('description', 'part_number');
        if ($parts->isEmpty()) {
            return collect();
        }
        $list = $parts->keys()->all();
        $uo = DB::table('pur_order_lines as l')->join('pur_orders as o', 'o.id', '=', 'l.order_id')->where('o.unit', $unit)->where('o.status', 'open')->whereIn('l.part_number', $list)->whereColumn('l.qty', '>', 'l.received_qty')
            ->groupBy('l.part_number')->selectRaw('l.part_number, SUM(l.qty - l.received_qty) as q')->pluck('q', 'part_number');
        $ui = DB::table('str_grn_lines as l')->join('str_grns as g', 'g.id', '=', 'l.grn_id')->where('g.unit', $unit)->whereIn('l.part_number', $list)
            ->groupBy('l.part_number')->selectRaw('l.part_number, SUM(CASE WHEN l.qty_received - l.qty_accepted - l.qty_quarantine - l.qty_quarantine_accepted - l.qty_conditional - l.qty_rework - l.qty_rejected - l.qty_scrap - l.qty_nrdc > 0 THEN l.qty_received - l.qty_accepted - l.qty_quarantine - l.qty_quarantine_accepted - l.qty_conditional - l.qty_rework - l.qty_rejected - l.qty_scrap - l.qty_nrdc ELSE 0 END) as q')->pluck('q', 'part_number');
        $stock = DB::table('str_stock')->where('unit', $unit)->whereIn('part_number', $list)->pluck('on_hand', 'part_number');
        $issued = DB::table('str_issue_lines as l')->join('str_issues as i', 'i.id', '=', 'l.issue_id')->join('str_issue_orders as o', 'o.iss_no', '=', 'i.iss_no')->where('o.unit', $unit)->where('o.system_generated', true)
            ->where('o.completed', '!=', 5)->whereRaw('o.ord_qty - o.comp_qty > 0')->whereIn('l.part_number', $list)->groupBy('l.part_number')->selectRaw('l.part_number, SUM(l.qty - l.qty_returned - l.qty_line_rejected) as q')->pluck('q', 'part_number');
        $shop = DB::table('ms_shop_orders')->where('unit', $unit)->whereNull('cancel_by_code')->whereIn('part_number', $list)->groupBy('part_number')->selectRaw('part_number, SUM(qty - acc_qty - rej_qty) as q')->pluck('q', 'part_number');

        return collect($list)->map(fn ($p) => ['part_number' => $p, 'description' => $parts[$p], 'uo' => max(0, (float) ($uo[$p] ?? 0)), 'ui' => max(0, (float) ($ui[$p] ?? 0)), 'stock' => max(0, (float) ($stock[$p] ?? 0)),
            'wip' => max(0, (float) ($issued[$p] ?? 0)) + max(0, (float) ($shop[$p] ?? 0)), 'fg' => 0.0])
            ->filter(fn ($r) => $r['uo'] + $r['ui'] + $r['stock'] + $r['wip'] + $r['fg'] > 0)->sortBy('part_number')->values();
    }

    /** Actions allowed at a stage. @return array<int, string> */
    public static function actions(string $stage): array
    {
        return collect(config('fcc_bom_eco.actions'))->filter(fn ($a) => in_array($stage, $a[1], true))->map(fn ($a) => $a[0])->all();
    }

    /**
     * Desktop Change Management: every quantity in the pipeline needs an action allowed at its stage. Quantities are kept as they stood.
     *
     * @param  array<string, array<string, mixed>>  $actions  part => stage => action code
     */
    public function saveDispositions(string $ecoNo, int $unit, array $actions, User $by): void
    {
        $e = $this->find($ecoNo);
        if ($e->eco_at === null || in_array(self::status($e), ['rejected', 'short_closed'], true)) {
            throw ValidationException::withMessages(['cm' => 'Prepare the ECO before change management.']);
        }
        if ($e->cm_issued || $e->cm_approved_at !== null) {
            throw ValidationException::withMessages(['cm' => 'Disposition action is already issued for approval.']);
        }
        $rows = $this->pipeline($ecoNo, $unit);
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['cm' => 'No stock of these parts is in the pipeline.']);
        }
        foreach ($rows as $r) {
            foreach (array_keys(config('fcc_bom_eco.stages')) as $stage) {
                $action = $actions[$r['part_number']][$stage] ?? null;
                if ($r[$stage] > 0 && ! isset(self::actions($stage)[(int) $action])) {
                    throw ValidationException::withMessages(["cm.{$r['part_number']}.{$stage}" => "Kindly choose the action for {$r['part_number']} ".strtolower(config('fcc_bom_eco.stages')[$stage]).'.']);
                }
            }
        }
        DB::transaction(function () use ($ecoNo, $rows, $actions, $by) {
            DB::table('bom_eco_dispositions')->where('eco_no', $ecoNo)->delete();
            foreach ($rows as $r) {
                $values = ['eco_no' => $ecoNo, 'part_number' => $r['part_number']];
                foreach (array_keys(config('fcc_bom_eco.stages')) as $stage) {
                    $values["{$stage}_qty"] = $r[$stage];
                    $values["{$stage}_action"] = $r[$stage] > 0 ? (int) $actions[$r['part_number']][$stage] : null;
                }
                DB::table('bom_eco_dispositions')->insert($values);
            }
            $this->update($ecoNo, ['cm_by_code' => $this->code($by)]);
        });
    }

    public function issueDispositions(string $ecoNo): void
    {
        $e = $this->find($ecoNo);
        if ($e->cm_by_code === null || $e->cm_issued) {
            throw ValidationException::withMessages(['cm' => 'Save the disposition actions before issuing them for approval.']);
        }
        $this->update($ecoNo, ['cm_issued' => true]);
    }

    public function approveDispositions(string $ecoNo, User $by): void
    {
        $e = $this->find($ecoNo);
        if (! $e->cm_issued || $e->cm_approved_at !== null) {
            throw ValidationException::withMessages(['cm' => 'Only disposition actions issued for approval can be approved.']);
        }
        if ($e->cm_by_code === $this->code($by)) {
            throw ValidationException::withMessages(['cm' => 'Same user cannot approve the change management.']);
        }
        $this->update($ecoNo, ['cm_approved_by_code' => $this->code($by), 'cm_approved_at' => now()]);
    }

    public function returnDispositions(string $ecoNo): void
    {
        $e = $this->find($ecoNo);
        if (! $e->cm_issued || $e->cm_approved_at !== null) {
            throw ValidationException::withMessages(['cm' => 'Only disposition actions issued for approval can be returned.']);
        }
        $this->update($ecoNo, ['cm_issued' => false]);
    }

    private function mustBe(string $ecoNo, string $status, string $message): object
    {
        $e = $this->find($ecoNo);
        if (self::status($e) !== $status) {
            throw ValidationException::withMessages(['eco' => $message]);
        }

        return $e;
    }

    private function update(string $ecoNo, array $values): void
    {
        DB::table('bom_ecos')->where('eco_no', $ecoNo)->update($values + ['updated_at' => now()]);
    }

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }
}

<?php

namespace Modules\Sales\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Mail\ContractReviewReleased;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Support\Money;
use Throwable;

/**
 * Contract review (CR Rev 4.4, 2.4): ContractReviewNew + ContractReviewApproval.
 */
class ContractReviewService
{
    /** Child tables saved from the screen: relation => columns. */
    public const CHILDREN = [
        'designStds' => ['valve_style_id', 'design_std_id', 'end_con_std_id', 'f2f_std_id'],
        'requirements' => ['type', 'category_id', 'description'],
        'csp' => ['work_order_line_id', 'part_no', 'quantity', 'estimated_cost'],
        'legalItems' => ['clause', 'requirement', 'document_ref'],
        'milestones' => ['milestone_id', 'credit_term_id', 'percent', 'expected_proforma_date', 'expected_collection_date'],
        'charges' => ['charge_id', 'description', 'value'],
        'shipTo' => ['code', 'customer_id', 'address', 'attention'],
        'documents' => ['doc_desc_id', 'originator_id', 'doc_ref_no', 'issue_no', 'issue_date', 'customer_level', 'active'],
    ];

    /** Serial-number columns the review may change (CDD, pricing, shipping). */
    public const LINE_FIELDS = [
        'tag_no', 'cdd', 'exworks_date', 'ack_delivery_date', 'csp', 'product_category_id', 'po_sl_no', 'ship_to_code',
        'lp_total', 'lp_factor', 'discount_from_lp', 'markup_cost_bo', 'markup_bo_pct', 'markup_cost_mfg', 'markup_mfg_pct',
        'agency_commission_pct', 'exworks_unpacked', 'exp_gross_margin', 'despatch_mode', 'valve_with_spares',
        'unit_price', 'discount_pct',
    ];

    public function __construct(private SerialNumberService $serials) {}

    /** Start the contract review of a work order ("New"); Bill to / Sold to default to the customer. */
    public function start(WorkOrder $wo, User $by): ContractReview
    {
        if ($wo->status !== 'open') {
            throw ValidationException::withMessages(['work_order' => "{$wo->wo_no} is {$wo->status}."]);
        }

        return DB::transaction(function () use ($wo, $by) {
            $cr = $wo->contractReview()->first();
            if ($cr !== null) {
                return $cr;
            }
            $cr = $wo->contractReview()->make([
                'cr_date' => now()->toDateString(),
                'bill_to_id' => $wo->customer_id,
                'sold_to_id' => $wo->customer_id,
                'legal_flags' => [],
            ]);
            $cr->stage = ContractReview::NEW;
            $cr->created_by = $by->id;
            $cr->updated_by = $by->id;
            $cr->save();
            $cr->shipTo()->create(['code' => 'A', 'customer_id' => $wo->end_user_id ?? $wo->customer_id]);

            return $cr;
        });
    }

    /**
     * Generate / update serial numbers. After the first successful generation the
     * review becomes a draft (2.4 "New" behaviour).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{created: int, updated: int, removed: int}
     */
    public function generateSerials(ContractReview $cr, array $items, User $by): array
    {
        $this->assertEditable($cr);
        $result = $this->serials->generate($cr->workOrder, $items);

        if ($cr->stage === ContractReview::NEW) {
            $cr->stage = ContractReview::DRAFT;
        }
        $cr->changed_sections = array_values(array_unique(array_merge($cr->changed_sections ?? [], ['1a'])));
        $cr->updated_by = $by->id;
        $cr->save();

        return $result;
    }

    /**
     * Save as draft. Only the sections ticked as modified are checked (ValidationDraft).
     * $loadedAt: when the user opened the screen; a later save by someone else blocks this one.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array<int, array<string, mixed>>>  $children  relation => rows
     * @param  array<int, array<string, mixed>>  $lines  line id => serial fields
     * @param  array<int, string>  $changedSections
     */
    public function saveDraft(ContractReview $cr, array $data, array $children, array $lines, array $changedSections, User $by, ?CarbonInterface $loadedAt = null): ContractReview
    {
        $this->assertEditable($cr);
        if ($loadedAt !== null && $cr->updated_at !== null && $cr->updated_at->gt($loadedAt)) {
            throw ValidationException::withMessages(['conflict' => 'Someone else saved this contract review after you opened it. Reload the page to see their changes.']);
        }
        $changedSections = array_values(array_intersect(array_keys(config('fcc_sales.cr_sections')), $changedSections));

        $cr = DB::transaction(function () use ($cr, $data, $children, $lines, $changedSections, $by) {
            $cr->fill(array_intersect_key($data, array_flip(ContractReview::EDITABLE)));
            $cr->changed_sections = $changedSections;
            if ($cr->stage === ContractReview::NEW && $cr->workOrder->lines()->exists()) {
                $cr->stage = ContractReview::DRAFT;
            }
            $cr->updated_by = $by->id;
            $cr->save();

            $this->saveChildren($cr, $children);
            $this->saveLines($cr, $lines);

            return $cr->refresh();
        });

        $problems = $this->problems($cr, $changedSections);
        if ($problems !== []) {
            // Saved, but tell the user what is missing in the sections they ticked.
            throw ValidationException::withMessages(['sections' => $this->flatten($problems)]);
        }

        return $cr;
    }

    /**
     * Problems per section code. With $sections = null every section is checked
     * (complete / approval: "All mandatory Contract Review details must be completed").
     *
     * @param  array<int, string>|null  $sections
     * @return array<string, array<int, string>>
     */
    public function problems(ContractReview $cr, ?array $sections = null): array
    {
        $cr->load('workOrder.lines', 'designStds', 'legalItems', 'milestones', 'shipTo', 'requirements');
        $wo = $cr->workOrder;
        $lines = $wo->lines;
        $check = fn (string $code) => $sections === null || in_array($code, $sections, true);
        $p = [];

        if ($check('1a')) {
            if ($lines->isEmpty()) {
                $p['1a'][] = 'Serial numbers have not been generated.';
            } else {
                $valves = $lines->where('kind', 'valve')->count();
                $spares = (int) $lines->whereIn('kind', ['spare', 'service'])->sum(fn ($l) => (float) $l->quantity);
                if ($valves !== (int) $wo->valve_qty || $spares !== (int) $wo->spare_qty) {
                    $p['1a'][] = "Serial numbers ({$valves} valves, {$spares} spares) do not match the OA ({$wo->valve_qty} valves, {$wo->spare_qty} spares).";
                }
            }
        }
        if ($check('1b') && $cr->designStds->contains(fn ($d) => blank($d->valve_style_id))) {
            $p['1b'][] = 'Every design standard row needs a valve style.';
        }
        foreach (['1c' => 'non_standard', '1d' => 'deviation', '1e' => 'unstated'] as $code => $type) {
            if ($check($code) && $cr->requirements->where('type', $type)->contains(fn ($r) => blank($r->description))) {
                $p[$code][] = 'Every row needs a description.';
            }
        }
        if ($check('1f') && (blank($cr->gad_template) || blank($cr->gad_views_id))) {
            $p['1f'][] = 'GAD template and GAD views are required.';
        }
        if ($check('2a')) {
            if ($cr->legalItems->isEmpty()) {
                $p['2a'][] = 'Add at least one legal requirement / document.';
            }
            if (array_filter($cr->legal_flags ?? []) === []) {
                $p['2a'][] = 'Tick the applicable legal requirements (or "Not applicable").';
            }
        }
        if ($check('3a')) {
            $missing = $lines->filter(fn ($l) => $l->cdd === null)->count();
            if ($lines->isNotEmpty() && $missing > 0) {
                $p['3a'][] = "{$missing} serial number(s) have no contractual delivery date (CDD).";
            }
        }
        if ($check('4aCT')) {
            if (blank($cr->payment_terms_id)) {
                $p['4aCT'][] = 'Payment terms are required.';
            }
            if ($cr->milestones->isNotEmpty()) {
                $total = Money::sum($cr->milestones->map(fn ($m) => (string) $m->percent)->all());
                if ($total !== '100.00') {
                    $p['4aCT'][] = "Milestone payments add up to {$total}%, they must total 100%.";
                }
            }
        }
        if ($check('4bST')) {
            foreach (['price_basis_id' => 'Price basis', 'delivery_terms_id' => 'Delivery terms'] as $field => $label) {
                if (blank($cr->{$field})) {
                    $p['4bST'][] = "{$label} is required.";
                }
            }
        }
        if ($check('4b') && blank($cr->packing_preservation_id)) {
            $p['4b'][] = 'Packing and preservation is required.';
        }
        if ($check('BIS')) {
            if (blank($cr->bill_to_id)) {
                $p['BIS'][] = 'Bill to address is required.';
            }
            if (blank($cr->sold_to_id)) {
                $p['BIS'][] = 'Sold to address is required.';
            }
            if ($cr->shipTo->filter(fn ($s) => $s->customer_id || filled($s->address))->isEmpty()) {
                $p['BIS'][] = 'At least one ship to address is required.';
            }
        }

        return $p;
    }

    /** CR complete (ProcessCRComplete): everything must be filled in. */
    public function complete(ContractReview $cr, string $description, User $by): ContractReview
    {
        if ($cr->stage !== ContractReview::DRAFT) {
            throw ValidationException::withMessages(['stage' => 'Only a draft contract review can be completed.']);
        }
        if (trim($description) === '') {
            throw ValidationException::withMessages(['description' => 'Enter the description of change for this issue.']);
        }
        if ($cr->issue_no > 0 && ($cr->changed_sections ?? []) === []) {
            throw ValidationException::withMessages(['description' => 'Tick the sections changed in this amendment.']);
        }
        $problems = $this->problems($cr);
        if ($problems !== []) {
            throw ValidationException::withMessages(['sections' => $this->flatten($problems)]);
        }

        $cr->stage = ContractReview::COMPLETED;
        $cr->rework = false;
        $cr->rework_reason = null;
        $cr->completion_remarks = mb_substr(trim($description), 0, 255);
        $cr->completed_by = $by->id;
        $cr->completed_at = now();
        $cr->updated_by = $by->id;
        $cr->save();

        return $cr;
    }

    /** Approver sends the review back to the application engineer. */
    public function returnForRework(ContractReview $cr, string $reason, User $by): ContractReview
    {
        if ($cr->stage !== ContractReview::COMPLETED) {
            throw ValidationException::withMessages(['stage' => 'Only a completed contract review can be returned.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give the reason for rework.']);
        }
        $cr->stage = ContractReview::DRAFT;
        $cr->rework = true;
        $cr->rework_reason = mb_substr(trim($reason), 0, 255);
        $cr->updated_by = $by->id;
        $cr->save();

        return $cr;
    }

    /**
     * Approve and release (CR_release): validate, record the issue with prepared /
     * approved by and changed clauses, store the snapshot, lock the review, mail engineering.
     */
    public function approve(ContractReview $cr, User $by): ContractReview
    {
        if ($cr->stage !== ContractReview::COMPLETED) {
            throw ValidationException::withMessages(['stage' => 'Only a completed contract review can be approved.']);
        }
        $problems = $this->problems($cr);
        if ($problems !== []) {
            throw ValidationException::withMessages(['sections' => $this->flatten($problems)]);
        }

        $cr = DB::transaction(function () use ($cr, $by) {
            $issue = $cr->issue_no + 1;
            $clauses = $issue === 1 ? 'New' : implode(', ', $cr->changed_sections ?? []);

            $cr->workOrder->lines()->whereNull('rel_cr_issue')->update(['rel_cr_issue' => $issue]);
            $cr->documents()->whereNull('rel_cr_issue')->update(['rel_cr_issue' => $issue]);

            $cr->stage = ContractReview::APPROVED;
            $cr->issue_no = $issue;
            $cr->approved_by = $by->id;
            $cr->approved_at = now();
            $cr->updated_by = $by->id;
            $cr->save();

            $cr->revisions()->create([
                'issue_no' => $issue,
                'issue_date' => now()->toDateString(),
                'description' => $cr->completion_remarks ?? '',
                'clauses' => mb_substr($clauses, 0, 100),
                'prepared_by' => $cr->completed_by,
                'approved_by' => $by->id,
                'completed_at' => $cr->completed_at,
                'approved_at' => $cr->approved_at,
                'snapshot' => $this->snapshot($cr),
            ]);

            $cr->changed_sections = [];
            $cr->save();

            return $cr;
        });

        $this->notify($cr);

        return $cr;
    }

    /** Amend an approved review (2.4 Modify "Amend"); the next approval becomes issue N+1. */
    public function amend(ContractReview $cr, User $by): ContractReview
    {
        if ($cr->stage !== ContractReview::APPROVED) {
            throw ValidationException::withMessages(['stage' => 'Only an approved contract review can be amended.']);
        }
        $cr->stage = ContractReview::DRAFT;
        $cr->changed_sections = [];
        $cr->updated_by = $by->id;
        $cr->save();

        return $cr;
    }

    /**
     * Clear draft (ButtonclearDraft): a review never approved is removed with its
     * serial numbers; an amendment goes back to the last approved issue.
     */
    public function discardDraft(ContractReview $cr, User $by): ?ContractReview
    {
        $this->assertEditable($cr);

        return DB::transaction(function () use ($cr, $by) {
            if ($cr->issue_no === 0) {
                $cr->workOrder->lines()->delete();
                $cr->delete();

                return null;
            }

            $snapshot = $cr->revisions()->where('issue_no', $cr->issue_no)->firstOrFail()->snapshot;
            $cr->fill(array_intersect_key($snapshot['contract_review'], array_flip(ContractReview::EDITABLE)));
            $cr->stage = ContractReview::APPROVED;
            $cr->changed_sections = [];
            $cr->rework = false;
            $cr->updated_by = $by->id;
            $cr->save();

            $children = [];
            foreach (array_keys(self::CHILDREN) as $relation) {
                $children[$relation] = $snapshot['children'][$relation] ?? [];
            }
            $this->saveChildren($cr, $children);

            $released = collect($snapshot['lines'])->keyBy('id');
            $cr->workOrder->lines()->whereNotIn('id', $released->keys())->delete();
            foreach ($cr->workOrder->lines()->get() as $line) {
                $line->forceFill(array_intersect_key($released[$line->id], array_flip(array_merge(self::LINE_FIELDS, ['description', 'quantity']))))->save();
            }

            return $cr->refresh();
        });
    }

    /** Everything approved in an issue. @return array<string, mixed> */
    public function snapshot(ContractReview $cr): array
    {
        $cr->load(array_merge(array_keys(self::CHILDREN), ['workOrder.lines']));
        $children = [];
        foreach (self::CHILDREN as $relation => $columns) {
            $children[$relation] = $cr->{$relation}->map(fn ($row) => array_intersect_key($row->getAttributes(), array_flip($columns)))->all();
        }

        return [
            'contract_review' => $cr->getAttributes(),
            'children' => $children,
            'work_order' => $cr->workOrder->getAttributes(),
            'lines' => $cr->workOrder->lines->map->getAttributes()->all(),
        ];
    }

    /** @param array<string, array<int, string>> $problems @return array<int, string> */
    public function flatten(array $problems): array
    {
        $sections = config('fcc_sales.cr_sections');
        $out = [];
        foreach ($problems as $code => $messages) {
            foreach ($messages as $message) {
                $out[] = "{$code} {$sections[$code]}: {$message}";
            }
        }

        return $out;
    }

    /** @param array<string, array<int, array<string, mixed>>> $children */
    private function saveChildren(ContractReview $cr, array $children): void
    {
        $lineIds = $cr->workOrder->lines()->pluck('id')->all();
        foreach (self::CHILDREN as $relation => $columns) {
            if (! array_key_exists($relation, $children)) {
                continue;
            }
            $cr->{$relation}()->delete();
            foreach ($children[$relation] as $row) {
                $row = array_intersect_key($row, array_flip($columns));
                if ($relation === 'csp' && ! in_array((int) ($row['work_order_line_id'] ?? 0), $lineIds, true)) {
                    continue; // serial no longer exists
                }
                $cr->{$relation}()->create($row);
            }
        }
    }

    /** @param array<int, array<string, mixed>> $lines */
    private function saveLines(ContractReview $cr, array $lines): void
    {
        foreach ($cr->workOrder->lines()->whereIn('id', array_keys($lines))->get() as $line) {
            $line->fill(array_intersect_key($lines[$line->id], array_flip(self::LINE_FIELDS)));
            $line->save();
        }
    }

    private function assertEditable(ContractReview $cr): void
    {
        if (! $cr->isEditable()) {
            throw ValidationException::withMessages([
                'stage' => $cr->stage === ContractReview::COMPLETED
                    ? 'The contract review is complete and waiting for approval.'
                    : "Issue {$cr->issue_no} is approved. Use Amend to change it.",
            ]);
        }
    }

    /** E-mail engineering on approval; a mail failure never undoes the approval. */
    private function notify(ContractReview $cr): void
    {
        $to = config('fcc_sales.cr_release_notify', []);
        if ($to === []) {
            return;
        }
        try {
            Mail::to($to)->send(new ContractReviewReleased($cr->load('workOrder.customer')));
        } catch (Throwable $e) {
            report($e);
            session()->flash('error', 'The contract review was approved, but the e-mail to engineering could not be sent.');
        }
    }
}

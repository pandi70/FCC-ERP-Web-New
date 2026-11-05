<?php

namespace Modules\Sales\Livewire;

use App\Support\UnitContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\Core\Services\LookupService;
use Modules\Sales\Livewire\Concerns\FormOptions;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Services\ContractReviewService;
use Modules\Sales\Services\PriceSheetService;
use Modules\Sales\Services\SerialNumberService;
use Modules\Sales\Support\Money;

/**
 * ContractReviewNew + ContractReviewApproval (CR Rev 4.4, 2.4) for one work order.
 */
class ContractReviewForm extends Component
{
    use FormOptions, WithFileUploads;

    public int $workOrderId;

    public ?int $reviewId = null;

    public bool $readOnly = true;

    public ?string $loadedAt = null;

    public string $notice = '';

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, string> */
    public array $legalFlags = [];

    /** @var array<int, string> section codes ticked as modified (CROECaption) */
    public array $changedSections = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    public array $rows = [];

    /** @var array<int|string, array<string, mixed>> serial number fields by line id */
    public array $lines = [];

    /** @var array<int, array<string, mixed>> line items for serial number generation */
    public array $items = [];

    public $excel = null;

    public $priceExcel = null;

    public string $completeNote = '';

    public string $reworkReason = '';

    private const ROW_DEFAULTS = [
        'designStds' => ['valve_style_id' => '', 'design_std_id' => '', 'end_con_std_id' => '', 'f2f_std_id' => ''],
        'requirements' => ['type' => 'non_standard', 'category_id' => '', 'description' => ''],
        'csp' => ['work_order_line_id' => '', 'part_no' => '', 'quantity' => '1', 'estimated_cost' => '0'],
        'legalItems' => ['clause' => '', 'requirement' => '', 'document_ref' => ''],
        'milestones' => ['milestone_id' => '', 'credit_term_id' => '', 'percent' => '', 'expected_proforma_date' => '', 'expected_collection_date' => ''],
        'charges' => ['charge_id' => '', 'description' => '', 'value' => '0'],
        'shipTo' => ['code' => '', 'customer_id' => '', 'address' => '', 'attention' => ''],
        'documents' => ['doc_desc_id' => '', 'originator_id' => '', 'doc_ref_no' => '', 'issue_no' => '0', 'issue_date' => '', 'customer_level' => '', 'active' => true],
    ];

    public function mount(WorkOrder $workOrder): void
    {
        Gate::authorize('sales.croe.view');
        abort_unless($workOrder->unit === app(UnitContext::class)->id(), 404);
        $this->workOrderId = $workOrder->id;

        if ($workOrder->contractReview !== null) {
            $this->load($workOrder->contractReview, request()->query('mode') === 'view');
        }
    }

    private function load(ContractReview $cr, bool $viewOnly = false): void
    {
        $cr->load(array_merge(array_keys(ContractReviewService::CHILDREN), ['workOrder.lines']));
        $this->reviewId = $cr->id;
        $this->readOnly = $viewOnly || ! $cr->isEditable() || Gate::denies('sales.croe.update');
        $this->loadedAt = $cr->updated_at?->toDateTimeString();

        foreach (ContractReview::EDITABLE as $field) {
            if (in_array($field, ['legal_flags'], true)) {
                continue;
            }
            $value = $cr->{$field};
            $this->form[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value ?? '');
        }
        $this->legalFlags = array_keys(array_filter($cr->legal_flags ?? []));
        $this->changedSections = $cr->changed_sections ?? [];

        foreach (ContractReviewService::CHILDREN as $relation => $columns) {
            $this->rows[$relation] = $cr->{$relation}->map(function ($row) use ($columns) {
                $out = [];
                foreach ($columns as $c) {
                    $v = $row->{$c};
                    $out[$c] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_bool($v) ? $v : ($v ?? ''));
                }

                return $out;
            })->all();
        }

        $this->lines = [];
        foreach ($cr->workOrder->lines as $line) {
            $row = [];
            foreach (ContractReviewService::LINE_FIELDS as $f) {
                $v = $line->{$f};
                $row[$f] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_bool($v) ? $v : ($v ?? ''));
            }
            $this->lines[$line->id] = $row;
        }

        $this->items = $this->itemsFromLines($cr->workOrder);
    }

    /** Rebuild the line-item grid from existing serial numbers (one row per item number). @return array<int, array<string, mixed>> */
    private function itemsFromLines(WorkOrder $wo): array
    {
        return $wo->lines->groupBy('item_no')->map(function ($group, $itemNo) {
            $first = $group->first();

            return [
                'item_no' => $itemNo, 'kind' => $first->kind,
                'quantity' => $first->kind === 'valve' ? $group->count() : (string) (float) $first->quantity,
                'tag_no' => $first->tag_no ?? '', 'part_no' => $first->part_no ?? '', 'description' => $first->description,
                'valve_size' => $first->valve_size ?? '', 'rating' => $first->rating ?? '', 'model' => $first->model ?? '',
                'body_material' => $first->body_material ?? '', 'trim_material' => $first->trim_material ?? '',
                'uom' => $first->uom, 'unit_price' => (string) $first->unit_price, 'discount_pct' => (string) $first->discount_pct,
                'requested_delivery_date' => $first->requested_delivery_date?->format('Y-m-d') ?? '',
            ];
        })->values()->all();
    }

    // ---------------------------------------------------------------- rows

    public function addRow(string $relation, ?string $type = null): void
    {
        abort_unless(array_key_exists($relation, self::ROW_DEFAULTS), 404);
        $row = self::ROW_DEFAULTS[$relation];
        if ($relation === 'requirements' && in_array($type, ['non_standard', 'deviation', 'unstated'], true)) {
            $row['type'] = $type;
        }
        if ($relation === 'shipTo') {
            $used = array_column($this->rows['shipTo'] ?? [], 'code');
            $row['code'] = collect(['A', 'B', 'C', 'D'])->first(fn ($c) => ! in_array($c, $used, true)) ?? '';
            if ($row['code'] === '') {
                return; // A-D all used
            }
        }
        $this->rows[$relation][] = $row;
    }

    public function removeRow(string $relation, int $index): void
    {
        unset($this->rows[$relation][$index]);
        $this->rows[$relation] = array_values($this->rows[$relation]);
    }

    public function addItem(): void
    {
        $next = (int) collect($this->items)->max('item_no') + 1;
        $this->items[] = ['item_no' => $next, 'kind' => 'valve', 'quantity' => 1, 'tag_no' => '', 'part_no' => '', 'description' => '',
            'valve_size' => '', 'rating' => '', 'model' => '', 'body_material' => '', 'trim_material' => '', 'uom' => 'NOS',
            'unit_price' => '0', 'discount_pct' => '0', 'requested_delivery_date' => ''];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    /** Fill the CDD of every serial number with one date. */
    public function applyCddToAll(string $date): void
    {
        foreach (array_keys($this->lines) as $id) {
            $this->lines[$id]['cdd'] = $date;
        }
    }

    /**
     * Price verification sheet (Commercial & shipping > Pricing), as the desktop buttonPriceUpload:
     * values go onto the screen and are kept with "Save as draft".
     */
    public function uploadPrices(PriceSheetService $prices): void
    {
        abort_if($this->readOnly, 403);
        Gate::authorize('sales.croe.update');
        $this->validate(['priceExcel' => ['required', 'file', 'mimes:xlsx,xls,xlsm', 'max:5120']], [], ['priceExcel' => 'price verification file']);

        $values = $prices->read(WorkOrder::findOrFail($this->workOrderId), $this->priceExcel->getRealPath());
        $this->priceExcel = null;
        foreach ($values as $id => $fields) {
            if (! isset($this->lines[$id])) {
                continue;
            }
            foreach ($fields as $field => $value) {
                $this->lines[$id][$field] = $field === 'valve_with_spares' ? (bool) $value : ($value ?? '');
            }
        }
        $this->changedSections = array_values(array_unique(array_merge($this->changedSections, ['4bST'])));
        $this->notice = 'Price verification sheet loaded for '.count($values).' serial number(s). Check the figures and click "Save as draft" to keep them.';
    }

    // ---------------------------------------------------------------- actions

    public function generateSerials(ContractReviewService $service): void
    {
        abort_if($this->readOnly, 403);
        Gate::authorize('sales.croe.update');
        $validated = $this->validate($this->itemRules());

        $result = $service->generateSerials($this->review(), array_map(fn ($i) => $this->nullEmpty($i), $validated['items']), auth()->user());
        $this->load($this->review());
        $this->notice = "Serial numbers: {$result['created']} created, {$result['updated']} updated, {$result['removed']} removed.";
    }

    public function uploadExcel(SerialNumberService $serials, ContractReviewService $service): void
    {
        abort_if($this->readOnly, 403);
        Gate::authorize('sales.croe.update');
        $this->validate(['excel' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120']], [], ['excel' => 'Excel file']);

        // The sheet's spec columns go straight to the service (the grid only edits the main fields).
        $items = $serials->readExcel(WorkOrder::findOrFail($this->workOrderId), $this->excel->getRealPath());
        $this->excel = null;
        $result = $service->generateSerials($this->review(), $items, auth()->user());
        $this->load($this->review());
        $this->notice = 'Valve_Spec sheet uploaded: '.count($items)." row(s). Serial numbers: {$result['created']} created, {$result['updated']} updated, {$result['removed']} removed.";
    }

    public function save(ContractReviewService $service): void
    {
        abort_if($this->readOnly, 403);
        Gate::authorize('sales.croe.update');

        try {
            $this->persist($service);
            $this->notice = 'Draft saved.';
        } catch (ValidationException $e) {
            if (! array_key_exists('sections', $e->errors())) {
                throw $e;
            }
            // Saved, but ticked sections are incomplete.
            $this->load($this->review());
            $this->notice = 'Draft saved. The ticked sections still have missing items (see below).';
            $this->setErrorBag($e->validator->errors());
        }
    }

    public function complete(ContractReviewService $service): void
    {
        abort_if($this->readOnly, 403);
        Gate::authorize('sales.croe.update');
        $this->validate(['completeNote' => ['required', 'string', 'max:255']], [], ['completeNote' => 'description of change']);

        try {
            $this->persist($service);
        } catch (ValidationException $e) {
            if (! array_key_exists('sections', $e->errors())) {
                throw $e;
            }
        }
        $cr = $service->complete($this->review(), $this->completeNote, auth()->user());
        $this->completeNote = '';
        $this->load($cr);
        $this->notice = 'Contract review completed and sent for approval.';
    }

    public function approve(ContractReviewService $service): void
    {
        Gate::authorize('sales.croe.approve');
        $cr = $service->approve($this->review(), auth()->user());
        $this->load($cr);
        $this->notice = "Contract review approved and released as issue {$cr->issue_no}.";
    }

    public function returnForRework(ContractReviewService $service): void
    {
        Gate::authorize('sales.croe.approve');
        $this->validate(['reworkReason' => ['required', 'string', 'max:255']], [], ['reworkReason' => 'reason']);
        $cr = $service->returnForRework($this->review(), $this->reworkReason, auth()->user());
        $this->reworkReason = '';
        $this->load($cr);
        $this->notice = 'Returned to the application engineer for rework.';
    }

    public function amend(ContractReviewService $service): void
    {
        Gate::authorize('sales.croe.update');
        $cr = $service->amend($this->review(), auth()->user());
        $this->load($cr);
        $this->notice = "Amendment started. Tick the sections you change; the next approval becomes issue {$cr->nextIssueNo()}.";
    }

    private function persist(ContractReviewService $service): void
    {
        $validated = $this->validate($this->rules());
        $data = $this->nullEmpty($validated['form']);
        $data['legal_flags'] = array_fill_keys($this->legalFlags, true);

        $children = [];
        foreach (array_keys(ContractReviewService::CHILDREN) as $relation) {
            $children[$relation] = array_map(fn ($r) => $this->nullEmpty($r), $validated['rows'][$relation] ?? []);
        }
        $children['documents'] = array_map(fn ($d) => ['active' => (bool) ($d['active'] ?? false)] + $d, $children['documents']);
        $lines = [];
        $wo = WorkOrder::findOrFail($this->workOrderId);
        foreach ($validated['lines'] ?? [] as $id => $l) {
            $lines[(int) $id] = $this->nullEmpty($l);
            $lines[(int) $id]['csp'] = (bool) ($this->lines[$id]['csp'] ?? false);
            $lines[(int) $id]['unit_price'] ??= 0;
            $lines[(int) $id]['discount_pct'] ??= 0;
            $lines[(int) $id]['valve_with_spares'] = (bool) ($this->lines[$id]['valve_with_spares'] ?? false);
            // Expected gross margin, recalculated as the desktop did on upload
            $lines[(int) $id]['exp_gross_margin'] = PriceSheetService::derived($lines[(int) $id], (string) $wo->exchange_factor)['gross_margin'];
        }

        $service->saveDraft($this->review(), $data, $children, $lines, $this->changedSections, auth()->user(),
            $this->loadedAt ? Carbon::parse($this->loadedAt) : null);
        $this->load($this->review());
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        $int = ['nullable', 'integer'];
        $date = ['nullable', 'date'];
        $pct = ['nullable', 'numeric', 'between:0,100'];
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999999'];
        $customer = ['nullable', Rule::exists('customers', 'id')];
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];
        $lineIds = WorkOrder::findOrFail($this->workOrderId)->lines()->pluck('id')->all();

        return [
            'form.cr_date' => ['required', 'date'],
            'form.gad_template' => ['nullable', Rule::in(['fcc', 'customer'])], 'form.gad_views_id' => $int,
            'form.legalisation_id' => $int, 'form.legal_notes' => $text(5000),
            'form.ld_supply_limit' => $pct, 'form.ld_doc_limit' => $pct, 'form.ld_supply_undelivered' => $pct,
            'form.ld_supply_full_order' => $pct, 'form.ld_doc_undelivered' => $pct, 'form.ld_doc_full_order' => $pct,
            'form.payment_terms_id' => $int, 'form.credit_terms_id' => $int, 'form.payment_risk_id' => $int, 'form.credit_block_id' => $int,
            'form.retention_payment_id' => $int, 'form.warranty_id' => $int,
            'form.advance_bg_id' => $int, 'form.advance_bg_expiry' => $date, 'form.performance_bg_id' => $int,
            'form.performance_bg_expiry' => $date, 'form.cpbg_id' => $int, 'form.cpbg_expiry' => $date,
            'form.price_basis_id' => $int, 'form.price_basis_location' => $text(50), 'form.delivery_terms_id' => $int,
            'form.delivery_terms_location' => $text(50), 'form.packing_forwarding_id' => $int, 'form.packing_forwarding_value' => $money,
            'form.insurance_id' => $int, 'form.freight_id' => $int, 'form.freight_value' => $money, 'form.freight_forwarder' => $text(60),
            'form.final_destination' => $text(60), 'form.port_of_discharge' => $text(60), 'form.partial_shipment_id' => $int,
            'form.no_of_shipments' => ['nullable', 'integer', 'between:1,99'], 'form.shipping_invoice_id' => $int,
            'form.cert_of_origin_id' => $int, 'form.collection_note_id' => $int, 'form.delivery_note_pod_id' => $int,
            'form.packing_preservation_id' => $int, 'form.fumigation_id' => $int, 'form.made_in_india_id' => $int,
            'form.commissioning_spares_id' => $int, 'form.installation_supervision_id' => $int, 'form.site_location_id' => $int,
            'form.notify_party_id' => $customer, 'form.agent_id' => $customer, 'form.bill_to_id' => $customer,
            'form.bill_to_attention' => $text(100), 'form.sold_to_id' => $customer, 'form.sold_to_attention' => $text(100),
            'form.commercial_notes' => $text(5000), 'form.shipping_notes' => $text(5000),
            'legalFlags.*' => [Rule::in(array_keys(config('fcc_sales.legal_flags')))],
            'changedSections.*' => [Rule::in(array_keys(config('fcc_sales.cr_sections')))],

            'rows.designStds.*.valve_style_id' => ['required', 'integer'], 'rows.designStds.*.design_std_id' => $int,
            'rows.designStds.*.end_con_std_id' => $int, 'rows.designStds.*.f2f_std_id' => $int,
            'rows.requirements.*.type' => ['required', Rule::in(['non_standard', 'deviation', 'unstated'])],
            'rows.requirements.*.category_id' => $int, 'rows.requirements.*.description' => ['required', 'string', 'max:255'],
            'rows.csp.*.work_order_line_id' => ['required', Rule::in($lineIds)], 'rows.csp.*.part_no' => ['required', 'string', 'max:35'],
            'rows.csp.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999'], 'rows.csp.*.estimated_cost' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'rows.legalItems.*.clause' => $text(60), 'rows.legalItems.*.requirement' => ['required', 'string', 'max:255'],
            'rows.legalItems.*.document_ref' => $text(60),
            'rows.milestones.*.milestone_id' => ['required', 'integer'], 'rows.milestones.*.credit_term_id' => $int,
            'rows.milestones.*.percent' => ['required', 'numeric', 'gt:0', 'max:100'],
            'rows.milestones.*.expected_proforma_date' => $date, 'rows.milestones.*.expected_collection_date' => $date,
            'rows.charges.*.charge_id' => ['required', 'integer'], 'rows.charges.*.description' => $text(60),
            'rows.charges.*.value' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'rows.shipTo.*.code' => ['required', Rule::in(['A', 'B', 'C', 'D']), 'distinct'],
            'rows.shipTo.*.customer_id' => $customer, 'rows.shipTo.*.address' => $text(1000), 'rows.shipTo.*.attention' => $text(100),
            'rows.documents.*.doc_desc_id' => $int, 'rows.documents.*.originator_id' => $int,
            'rows.documents.*.doc_ref_no' => ['required', 'string', 'max:40'], 'rows.documents.*.issue_no' => ['required', 'integer', 'between:0,255'],
            'rows.documents.*.issue_date' => $date, 'rows.documents.*.customer_level' => $text(10), 'rows.documents.*.active' => ['boolean'],

            'lines.*.tag_no' => $text(60), 'lines.*.cdd' => $date, 'lines.*.exworks_date' => $date, 'lines.*.ack_delivery_date' => $date,
            'lines.*.csp' => ['boolean'], 'lines.*.product_category_id' => $int, 'lines.*.po_sl_no' => $text(20),
            'lines.*.ship_to_code' => ['nullable', Rule::in(['A', 'B', 'C', 'D'])],
            'lines.*.lp_total' => $money, 'lines.*.lp_factor' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'lines.*.discount_from_lp' => $pct, 'lines.*.markup_bo_pct' => ['nullable', 'numeric', 'between:0,999'],
            'lines.*.markup_mfg_pct' => ['nullable', 'numeric', 'between:0,999'], 'lines.*.agency_commission_pct' => $pct,
            'lines.*.markup_cost_bo' => $money, 'lines.*.markup_cost_mfg' => $money, 'lines.*.exworks_unpacked' => $money,
            'lines.*.despatch_mode' => $text(15), 'lines.*.valve_with_spares' => ['boolean'], 'lines.*.exp_gross_margin' => ['nullable', 'numeric'],
            'lines.*.unit_price' => $money, 'lines.*.discount_pct' => $pct,
        ];
    }

    /** @return array<string, mixed> */
    private function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_no' => ['required', 'integer', 'between:1,999', 'distinct'],
            'items.*.kind' => ['required', Rule::in(['valve', 'spare', 'service'])],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999'],
            'items.*.tag_no' => ['nullable', 'string', 'max:60'], 'items.*.part_no' => ['nullable', 'string', 'max:35'],
            'items.*.description' => ['required', 'string', 'max:150'],
            'items.*.valve_size' => ['nullable', 'string', 'max:10'], 'items.*.rating' => ['nullable', 'string', 'max:20'],
            'items.*.model' => ['nullable', 'string', 'max:30'], 'items.*.body_material' => ['nullable', 'string', 'max:100'],
            'items.*.trim_material' => ['nullable', 'string', 'max:100'], 'items.*.uom' => ['required', Rule::in(config('fcc_sales.uoms'))],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'items.*.discount_pct' => ['nullable', 'numeric', 'between:0,100'],
            'items.*.requested_delivery_date' => ['nullable', 'date'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'items.*.item_no.distinct' => 'Item numbers must be different.',
            'items.*.description.required' => 'Each item needs a description.',
            'rows.requirements.*.description.required' => 'Each row needs a description.',
            'rows.shipTo.*.code.distinct' => 'Each ship-to code (A-D) can be used once.',
            'rows.documents.*.doc_ref_no.required' => 'Each document needs a reference number.',
        ];
    }

    private function review(): ContractReview
    {
        return ContractReview::query()->where('work_order_id', $this->workOrderId)->findOrFail($this->reviewId);
    }

    public function render(ContractReviewService $service): View
    {
        $wo = WorkOrder::with(['customer', 'endUser', 'lines', 'quote', 'appEngineer', 'poHistory'])->findOrFail($this->workOrderId);
        $cr = $this->reviewId ? ContractReview::with(['revisions.preparedBy', 'revisions.approvedBy', 'completedBy', 'approvedBy'])->find($this->reviewId) : null;
        $customerIds = array_merge([$this->form['bill_to_id'] ?? null, $this->form['sold_to_id'] ?? null, $this->form['notify_party_id'] ?? null,
            $this->form['agent_id'] ?? null], array_column($this->rows['shipTo'] ?? [], 'customer_id'));

        return view('sales::livewire.contract-review-form', [
            'wo' => $wo,
            'cr' => $cr,
            'problems' => $cr && $cr->stage !== ContractReview::APPROVED ? $service->problems($cr) : [],
            'sections' => config('fcc_sales.cr_sections'),
            'legalFlagList' => config('fcc_sales.legal_flags'),
            'customers' => $this->customerOptions($customerIds),
            'currencyCode' => app(LookupService::class)->metaField('currency', 'code')[$wo->currency_id] ?? '',
            'l' => [
                'applicable' => $this->lookup('cr_applicable'), 'app_specify' => $this->lookup('cr_app_specify'),
                'payment_terms' => $this->lookup('payment_terms'), 'payment_risk' => $this->lookup('payment_risk'),
                'credit_block' => $this->lookup('croe_credit_block'), 'retention' => $this->lookup('retention_payment'),
                'warranty' => $this->lookup('cr_warranty'), 'price_basis' => $this->lookup('price_basis'),
                'misc' => $this->lookup('misc_expense'), 'packing' => $this->lookup('cr_packing_preservation'),
                'country' => $this->lookup('country'), 'valve_style' => $this->lookup('cr_valve_style'),
                'design_std' => $this->lookup('croe_design_std'), 'end_con_std' => $this->lookup('croe_end_con_std'),
                'f2f_std' => $this->lookup('croe_f2f_std'), 'dev_category' => $this->lookup('croe_dev_category'),
                'views' => $this->lookup('croe_views'), 'legalisation' => $this->lookup('croe_legalisation'),
                'milestone' => $this->lookup('milestone_payment'), 'credit_term' => $this->lookup('milestone_credit_term'),
                'charges' => $this->lookup('croe_other_charges'), 'doc_desc' => $this->lookup('croe_doc_desc'),
                'originator' => $this->lookup('croe_doc_originator'), 'product_category' => $this->lookup('croe_product_category'),
            ],
            'milestoneTotal' => Money::sum(array_map(fn ($m) => (string) ($m['percent'] ?? '0'), $this->rows['milestones'] ?? [])),
            'uoms' => config('fcc_sales.uoms'),
        ]);
    }
}

<?php

namespace Modules\Sales\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Core\Services\LookupService;
use Modules\Sales\Livewire\Concerns\FormOptions;
use Modules\Sales\Models\Quote;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Services\QuoteCustomerService;
use Modules\Sales\Services\WorkOrderService;

/**
 * OrderAcknowledgementNew (CR Rev 4.4, 2.3): new mode creates the work order and
 * its number; modify / view mode works on an existing work order.
 */
class AcknowledgementForm extends Component
{
    use FormOptions;

    public ?int $workOrderId = null;

    public ?int $quoteId = null;

    public bool $readOnly = false;

    public bool $reissue = false;

    /** Message for actions that do not reload the page. */
    public string $notice = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public const FIELDS = [
        'wo_type_id', 'wo_date', 'issue_date', 'customer_id', 'end_user_id', 'project', 'region_id', 'item_desc_id',
        'loi_no', 'loi_date', 'customer_po_no', 'customer_po_date', 'po_receipt_date', 'customer_delivery_date',
        'currency_id', 'exchange_factor', 'valve_qty', 'spare_qty', 'total_value', 'industry_id', 'market_segment_id',
        'app_engineer_id', 'contract_engineer_id', 'project_engineer_id', 'som_id', 'inspection_engineer_id',
        'external_sales_id', 'sales_director_id', 'inter_company', 'transaction_category_id', 'transaction_type_id',
        'order_intake_account_id', 'crm_reference', 'service_inhouse', 'service_supplied_by_fcc', 'service_bom_required',
        'scrap_order', 'kind_attention', 'oa_remarks',
    ];

    public function mount(?WorkOrder $workOrder = null): void
    {
        if ($workOrder !== null && $workOrder->exists) {
            Gate::authorize('sales.oa.view');
            abort_unless($workOrder->unit === app(UnitContext::class)->id(), 404);
            $this->workOrderId = $workOrder->id;
            $this->quoteId = $workOrder->quote_id;
            $this->readOnly = request()->query('mode') === 'view' || Gate::denies('sales.oa.update') || $workOrder->status !== 'open';
            foreach (self::FIELDS as $field) {
                $value = $workOrder->{$field};
                $this->form[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value ?? '');
            }
            foreach (['service_inhouse', 'service_supplied_by_fcc', 'service_bom_required'] as $f) {
                $this->form[$f] = $workOrder->{$f} === null ? '' : ($workOrder->{$f} ? '1' : '0');
            }
            $this->form['scrap_order'] = (bool) $workOrder->scrap_order;

            return;
        }

        Gate::authorize('sales.oa.create');
        $this->form = array_fill_keys(self::FIELDS, '');
        $this->form = array_merge($this->form, [
            'wo_date' => now()->toDateString(), 'issue_date' => now()->toDateString(), 'po_receipt_date' => now()->toDateString(),
            'exchange_factor' => '1', 'valve_qty' => 0, 'spare_qty' => 0, 'total_value' => '0', 'scrap_order' => false,
            'app_engineer_id' => auth()->id(),
        ]);
        if ($quoteId = request()->integer('quote')) {
            $this->prefillFromQuote($quoteId);
        }
    }

    /** From an approved quote: values, team and project come across; the customer must be in the customer master. */
    private function prefillFromQuote(int $quoteId): void
    {
        $quote = Quote::query()->inCurrentUnit()->with('customer', 'endUser')->findOrFail($quoteId);
        abort_if($quote->is_draft || $quote->work_order_id !== null, 422, 'This quote cannot be acknowledged (draft or already ordered).');

        $this->quoteId = $quote->id;
        $this->form = array_merge($this->form, [
            'project' => $quote->project ?? '',
            'customer_id' => $quote->customer?->customer_id ?? '',
            'end_user_id' => $quote->endUser?->customer_id ?? '',
            'currency_id' => $quote->currency_id ?? '',
            'exchange_factor' => (string) $quote->exchange_factor,
            'valve_qty' => $quote->valve_qty,
            'spare_qty' => $quote->spare_qty,
            'total_value' => (string) $quote->total_value,
            'industry_id' => $quote->industry_id ?? '',
            'app_engineer_id' => $quote->application_engineer_id ?? auth()->id(),
            'external_sales_id' => $quote->external_sales_id ?? '',
        ]);
    }

    /** Register the quote customer / end user in the customer master (2.1.1) and select it. */
    public function registerFromQuote(string $party, QuoteCustomerService $service): void
    {
        Gate::authorize('core.customers.create');
        abort_unless(in_array($party, ['customer', 'end_user'], true) && $this->quoteId, 404);
        $quote = Quote::with('customer', 'endUser')->findOrFail($this->quoteId);
        $qc = $party === 'customer' ? $quote->customer : $quote->endUser;
        abort_if($qc === null, 404);

        $customer = $service->registerAsCustomer($qc, auth()->user());
        $this->form[$party === 'customer' ? 'customer_id' : 'end_user_id'] = $customer->id;
        $this->notice = "{$qc->name} is registered as customer {$customer->code}. Complete its address on Masters > Customers.";
    }

    public function isService(): bool
    {
        $flag = app(LookupService::class)->metaField('wo_type', 'service')[(int) ($this->form['wo_type_id'] ?? 0)] ?? '';

        return strtoupper((string) $flag) === 'Y';
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        $customer = Rule::exists('customers', 'id');
        $user = ['nullable', Rule::exists('users', 'id')];
        $int = ['nullable', 'integer'];
        $service = $this->isService();

        return [
            'form.wo_type_id' => [$this->workOrderId ? 'nullable' : 'required', 'integer'],
            'form.wo_date' => ['required', 'date'],
            'form.issue_date' => ['required', 'date'],
            'form.customer_id' => ['required', $customer],
            'form.end_user_id' => ['nullable', $customer],
            'form.project' => ['nullable', 'string', 'max:150'],
            'form.region_id' => $int, 'form.item_desc_id' => $int,
            'form.loi_no' => ['required', 'string', 'max:50'],
            'form.loi_date' => ['nullable', 'date'],
            'form.customer_po_no' => ['required', 'string', 'max:50'],
            'form.customer_po_date' => ['required', 'date', 'before_or_equal:form.po_receipt_date'],
            'form.po_receipt_date' => ['required', 'date'],
            'form.customer_delivery_date' => ['nullable', 'date'],
            'form.currency_id' => ['required', 'integer'],
            'form.exchange_factor' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'form.valve_qty' => ['required', 'integer', 'min:0', 'max:99999'],
            'form.spare_qty' => ['required', 'integer', 'min:0', 'max:99999'],
            'form.total_value' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'form.industry_id' => $int, 'form.market_segment_id' => $int,
            'form.app_engineer_id' => ['required', Rule::exists('users', 'id')],
            'form.contract_engineer_id' => $user, 'form.project_engineer_id' => $user, 'form.som_id' => $user,
            'form.inspection_engineer_id' => $user, 'form.external_sales_id' => $user, 'form.sales_director_id' => $user,
            'form.inter_company' => ['nullable', 'string', 'max:4'],
            'form.transaction_category_id' => $int, 'form.transaction_type_id' => $int, 'form.order_intake_account_id' => $int,
            'form.crm_reference' => ['nullable', 'string', 'max:25'],
            // Service orders: location (in-house / site) and supplied by are required (2.3 validation)
            'form.service_inhouse' => [$service ? 'required' : 'nullable', Rule::in(['', '0', '1'])],
            'form.service_supplied_by_fcc' => [$service ? 'required' : 'nullable', Rule::in(['', '0', '1'])],
            'form.service_bom_required' => ['nullable', Rule::in(['', '0', '1'])],
            'form.scrap_order' => ['boolean'],
            'form.kind_attention' => ['nullable', 'string', 'max:100'],
            'form.oa_remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'form.customer_po_date.before_or_equal' => 'PO date must be on or before the PO receipt date.',
            'form.service_inhouse.required' => 'For a service order choose in-house or site.',
            'form.service_supplied_by_fcc.required' => 'For a service order choose who supplies it.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return collect(self::FIELDS)->mapWithKeys(fn ($f) => ["form.{$f}" => str_replace(['_id', '_'], ['', ' '], $f)])->all()
            + ['form.loi_no' => 'LOI number', 'form.customer_po_no' => 'PO number', 'form.wo_type_id' => 'WO type'];
    }

    public function save(WorkOrderService $service)
    {
        abort_if($this->readOnly, 403);
        $validated = $this->validate()['form'];

        $data = $this->nullEmpty($validated);
        foreach (['service_inhouse', 'service_supplied_by_fcc', 'service_bom_required'] as $f) {
            $data[$f] = ($data[$f] ?? null) === null || ! $this->isService() ? null : $data[$f] === '1';
        }
        $data['scrap_order'] = (bool) $this->form['scrap_order'];

        if ($this->workOrderId === null) {
            Gate::authorize('sales.oa.create');
            $quote = $this->quoteId ? Quote::query()->inCurrentUnit()->findOrFail($this->quoteId) : null;
            $wo = $service->create($data, auth()->user(), app(UnitContext::class)->id(), $quote);
            session()->flash('status', "Work order {$wo->wo_no} created. Next: contract review.");
        } else {
            Gate::authorize('sales.oa.update');
            $wo = $service->update(WorkOrder::query()->inCurrentUnit()->findOrFail($this->workOrderId), $data, auth()->user(), $this->reissue);
            session()->flash('status', "Work order {$wo->wo_no} saved".($this->reissue ? " - OA issue {$wo->issue_no}." : '.'));
        }

        return $this->redirectRoute('sales.oa.edit', $wo);
    }

    public function cancelOrder(WorkOrderService $service)
    {
        Gate::authorize('sales.oa.update');
        $wo = $service->cancel(WorkOrder::query()->inCurrentUnit()->findOrFail($this->workOrderId), auth()->user());
        session()->flash('status', "Work order {$wo->wo_no} cancelled.");

        return $this->redirectRoute('sales.oa.index');
    }

    public function render(): View
    {
        $wo = $this->workOrderId ? WorkOrder::with(['contractReview', 'poHistory.changedBy', 'quote', 'lines'])->find($this->workOrderId) : null;
        $quote = $this->quoteId ? Quote::with('customer', 'endUser')->find($this->quoteId) : null;
        $users = $this->userOptions(array_map(fn ($f) => $this->form[$f] ?? null,
            ['app_engineer_id', 'contract_engineer_id', 'project_engineer_id', 'som_id', 'inspection_engineer_id', 'external_sales_id', 'sales_director_id']));

        return view('sales::livewire.acknowledgement-form', [
            'wo' => $wo,
            'quote' => $quote,
            'isService' => $this->isService(),
            'customers' => $this->customerOptions([$this->form['customer_id'] ?? null, $this->form['end_user_id'] ?? null]),
            'users' => $users,
            'lists' => [
                'wo_type' => $this->lookup('wo_type'), 'region' => $this->lookup('sales_region'), 'item_desc' => $this->lookup('oa_item_desc'),
                'currency' => $this->lookup('currency'), 'industry' => $this->lookup('industry'), 'market_segment' => $this->lookup('market_segment'),
                'trans_category' => $this->lookup('croe_trans_category'), 'trans_type' => $this->lookup('croe_trans_type'),
                'intake' => $this->lookup('croe_order_intake_acc'),
            ],
            'woTypeCodes' => app(LookupService::class)->metaField('wo_type', 'code'),
        ]);
    }
}

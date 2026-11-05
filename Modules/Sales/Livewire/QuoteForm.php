<?php

namespace Modules\Sales\Livewire;

use App\Support\UnitContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Sales\Livewire\Concerns\FormOptions;
use Modules\Sales\Models\Quote;
use Modules\Sales\Services\QuoteService;

/**
 * QuoteRegisterMar25 (CR Rev 4.4, 2.2): General, Product and Revision tabs.
 * Save as draft skips validation; Save validates and gives the quote number.
 */
class QuoteForm extends Component
{
    use FormOptions;

    public ?int $quoteId = null;

    public bool $readOnly = false;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, string> */
    public array $certifications = [];

    /** @var array<int, array{payment_term_id: mixed, percent: mixed}> */
    public array $paymentTerms = [];

    /** @var array<int, array{series_id: mixed, quantity: mixed}> */
    public array $series = [];

    /** Description for a new revision row (Revision tab). */
    public string $revisionNote = '';

    public const FIELDS = [
        // General
        'proposal_type_id', 'customer_id', 'epc_tba', 'epc_na', 'epc_id', 'end_user_tba', 'end_user_id', 'project',
        'industry_id', 'trade_type_id', 'enquiry_type_id', 'application_engineer_id', 'team_leader_id', 'external_sales_id',
        'customer_enquiry_ref', 'mode_of_enquiry_id', 'enquiry_date', 'enquiry_receipt_date', 'due_date',
        'submission_type_id', 'submission_date', 'delay_reason_id', 'enquiry_status_id', 'explanation', 'order_lost_analysis',
        'order_expected_id', 'winning_probability', 'winning_probability_text', 'opportunities', 'risk_assessment', 'notes',
        'expected_order_date', 'expected_delivery_weeks', 'expected_shipment_date', 'emd_applicable_id',
        // Product
        'valve_line_items', 'spare_line_items', 'valve_qty', 'spare_qty', 'new_design_id', 'npd_requirement_id', 'npd_due_date',
        'ga_drawing_id', 'currency_id', 'total_value', 'exchange_factor', 'expected_margin_pct',
    ];

    private const BOOLEANS = ['epc_tba', 'epc_na', 'end_user_tba'];

    public function mount(?Quote $quote = null): void
    {
        if ($quote === null || ! $quote->exists) {
            Gate::authorize('sales.quotes.create');
            $this->form = array_fill_keys(self::FIELDS, '');
            $this->form = array_merge($this->form, [
                'epc_tba' => false, 'epc_na' => false, 'end_user_tba' => false,
                'valve_line_items' => 0, 'spare_line_items' => 0, 'valve_qty' => 0, 'spare_qty' => 0,
                'total_value' => '0', 'exchange_factor' => '1', 'application_engineer_id' => auth()->id(),
                'enquiry_receipt_date' => now()->toDateString(),
                'due_date' => now()->addDays((int) config('fcc_sales.quote_due_days'))->toDateString(),
            ]);

            return;
        }

        Gate::authorize('sales.quotes.view');
        $this->quoteId = $quote->id;
        $this->readOnly = request()->query('mode') === 'view' || Gate::denies('sales.quotes.update');
        foreach (self::FIELDS as $field) {
            $value = $quote->{$field};
            $this->form[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value ?? '');
        }
        foreach (self::BOOLEANS as $field) {
            $this->form[$field] = (bool) $quote->{$field};
        }
        $this->certifications = array_keys(array_filter($quote->certifications ?? []));
        $this->paymentTerms = $quote->paymentTerms->map(fn ($p) => ['payment_term_id' => $p->payment_term_id, 'percent' => (string) $p->percent])->all();
        $this->series = $quote->seriesQuantities->map(fn ($s) => ['series_id' => $s->series_id, 'quantity' => $s->quantity])->all();
    }

    /** Due date of submission follows the enquiry receipt date (+2 days). */
    public function updatedFormEnquiryReceiptDate(?string $value): void
    {
        if ($value) {
            $this->form['due_date'] = Carbon::parse($value)->addDays((int) config('fcc_sales.quote_due_days'))->toDateString();
        }
    }

    public function updatedFormEpcTba(bool $value): void
    {
        if ($value) {
            $this->form['epc_na'] = false;
            $this->form['epc_id'] = '';
        }
    }

    public function updatedFormEpcNa(bool $value): void
    {
        if ($value) {
            $this->form['epc_tba'] = false;
            $this->form['epc_id'] = '';
        }
    }

    public function updatedFormEndUserTba(bool $value): void
    {
        if ($value) {
            $this->form['end_user_id'] = '';
        }
    }

    public function addPaymentTerm(): void
    {
        $this->paymentTerms[] = ['payment_term_id' => '', 'percent' => ''];
    }

    public function removePaymentTerm(int $i): void
    {
        unset($this->paymentTerms[$i]);
        $this->paymentTerms = array_values($this->paymentTerms);
    }

    public function addSeries(): void
    {
        $this->series[] = ['series_id' => '', 'quantity' => ''];
    }

    public function removeSeries(int $i): void
    {
        unset($this->series[$i]);
        $this->series = array_values($this->series);
    }

    /** Format / length rules that apply to drafts too. @return array<string, mixed> */
    private function formatRules(): array
    {
        $qc = ['nullable', Rule::exists('quote_customers', 'id')];
        $user = ['nullable', Rule::exists('users', 'id')];
        $int = ['nullable', 'integer'];
        $date = ['nullable', 'date'];

        return [
            'form.proposal_type_id' => $int, 'form.customer_id' => $qc, 'form.epc_id' => $qc, 'form.end_user_id' => $qc,
            'form.epc_tba' => ['boolean'], 'form.epc_na' => ['boolean'], 'form.end_user_tba' => ['boolean'],
            'form.project' => ['nullable', 'string', 'max:150'], 'form.industry_id' => $int, 'form.trade_type_id' => $int,
            'form.enquiry_type_id' => $int, 'form.application_engineer_id' => $user, 'form.team_leader_id' => $user,
            'form.external_sales_id' => $user, 'form.customer_enquiry_ref' => ['nullable', 'string', 'max:90'],
            'form.mode_of_enquiry_id' => $int, 'form.enquiry_date' => $date, 'form.enquiry_receipt_date' => $date,
            'form.due_date' => $date, 'form.submission_type_id' => $int, 'form.submission_date' => $date,
            'form.delay_reason_id' => $int, 'form.enquiry_status_id' => $int,
            'form.explanation' => ['nullable', 'string', 'max:255'], 'form.order_lost_analysis' => ['nullable', 'string', 'max:255'],
            'form.order_expected_id' => $int, 'form.winning_probability' => ['nullable', 'integer', 'between:0,100'],
            'form.winning_probability_text' => ['nullable', 'string', 'max:255'], 'form.opportunities' => ['nullable', 'string', 'max:255'],
            'form.risk_assessment' => ['nullable', 'string', 'max:255'], 'form.notes' => ['nullable', 'string', 'max:255'],
            'form.expected_order_date' => $date, 'form.expected_delivery_weeks' => ['nullable', 'integer', 'between:0,520'],
            'form.expected_shipment_date' => $date, 'form.emd_applicable_id' => $int,
            'form.valve_line_items' => ['nullable', 'integer', 'min:0', 'max:9999'], 'form.spare_line_items' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'form.valve_qty' => ['nullable', 'integer', 'min:0', 'max:99999'], 'form.spare_qty' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'form.new_design_id' => $int, 'form.npd_requirement_id' => $int, 'form.npd_due_date' => $date, 'form.ga_drawing_id' => $int,
            'form.currency_id' => $int, 'form.total_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'form.exchange_factor' => ['nullable', 'numeric', 'gt:0', 'max:999999'], 'form.expected_margin_pct' => ['nullable', 'numeric', 'between:-100,100'],
            'certifications' => ['array'], 'certifications.*' => [Rule::in(array_keys(config('fcc_sales.quote_certifications')))],
            'paymentTerms.*.payment_term_id' => ['required', 'integer'], 'paymentTerms.*.percent' => ['required', 'numeric', 'gt:0', 'max:100'],
            'series.*.series_id' => ['required', 'integer'], 'series.*.quantity' => ['required', 'integer', 'min:1', 'max:99999'],
        ];
    }

    /** Extra rules for a confirmed save (validation()). @return array<string, mixed> */
    private function confirmRules(): array
    {
        return [
            'form.proposal_type_id' => ['required', 'integer'],
            'form.customer_id' => ['required', Rule::exists('quote_customers', 'id')],
            'form.epc_id' => [Rule::requiredIf(! $this->form['epc_tba'] && ! $this->form['epc_na']), 'nullable', Rule::exists('quote_customers', 'id')],
            'form.end_user_id' => [Rule::requiredIf(! $this->form['end_user_tba']), 'nullable', Rule::exists('quote_customers', 'id')],
            'form.project' => ['required', 'string', 'max:150'],
            'form.trade_type_id' => ['required', 'integer'],
            'form.enquiry_type_id' => ['required', 'integer'],
            'form.application_engineer_id' => ['required', Rule::exists('users', 'id')],
            'form.customer_enquiry_ref' => ['required', 'string', 'max:90'],
            'form.mode_of_enquiry_id' => ['required', 'integer'],
            'form.enquiry_receipt_date' => ['required', 'date'],
            'form.due_date' => ['required', 'date', 'after_or_equal:form.enquiry_receipt_date'],
            'form.enquiry_status_id' => ['required', 'integer'],
            'form.currency_id' => ['required', 'integer'],
            'form.total_value' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'form.exchange_factor' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'form.npd_due_date' => ['nullable', 'date', Rule::requiredIf(fn () => $this->yes('npd_requirement_id'))],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return collect(self::FIELDS)->mapWithKeys(fn ($f) => ["form.{$f}" => str_replace(['_id', '_'], ['', ' '], $f)])->all()
            + ['form.epc_id' => 'EPC (or tick TBA / NA)', 'form.end_user_id' => 'end user (or tick TBA)'];
    }

    public function saveDraft(QuoteService $service)
    {
        return $this->persist($service, true);
    }

    public function save(QuoteService $service)
    {
        return $this->persist($service, false);
    }

    private function persist(QuoteService $service, bool $asDraft)
    {
        abort_if($this->readOnly, 403);
        Gate::authorize($this->quoteId ? 'sales.quotes.update' : 'sales.quotes.create');

        $quote = $this->quoteId ? Quote::query()->inCurrentUnit()->findOrFail($this->quoteId) : null;
        if ($asDraft && $quote !== null && ! $quote->is_draft) {
            abort(403); // a saved quote cannot go back to draft
        }

        $rules = $asDraft ? $this->formatRules() : array_merge($this->formatRules(), $this->confirmRules());
        $validated = $this->validate($rules);

        if (! $asDraft && $this->paymentTerms !== [] && QuoteService::paymentTermsTotal($this->paymentTerms) !== '100.00') {
            $this->addError('paymentTerms', 'Payment terms must add up to 100%.');

            return null;
        }

        $data = $this->nullEmpty($validated['form']);
        foreach (self::BOOLEANS as $field) {
            $data[$field] = (bool) $this->form[$field];
        }
        foreach (['valve_line_items', 'spare_line_items', 'valve_qty', 'spare_qty'] as $field) {
            $data[$field] = (int) ($data[$field] ?? 0);
        }
        $data['total_value'] ??= 0;
        $data['exchange_factor'] ??= 1;
        $data['certifications'] = array_fill_keys($this->certifications, true);

        $saved = $service->save($quote, $data, $validated['paymentTerms'] ?? [], $validated['series'] ?? [],
            auth()->user(), app(UnitContext::class)->id(), $asDraft, $this->revisionNote ?: null);

        session()->flash('status', $asDraft ? 'Draft saved.' : "Quote {$saved->quote_no} saved.");

        return $this->redirectRoute('sales.quotes.edit', $saved);
    }

    private function yes(string $field): bool
    {
        $name = $this->lookup('quote_yes_no')[(int) ($this->form[$field] ?? 0)] ?? '';

        return str_starts_with(strtolower($name), 'y');
    }

    public function render(): View
    {
        $quote = $this->quoteId ? Quote::with(['revisions.author', 'workOrder'])->find($this->quoteId) : null;
        $chosenQc = [$this->form['customer_id'] ?? null, $this->form['epc_id'] ?? null, $this->form['end_user_id'] ?? null];

        return view('sales::livewire.quote-form', [
            'quote' => $quote,
            'quoteCustomers' => $this->quoteCustomerOptions($chosenQc),
            'users' => $this->userOptions([$this->form['application_engineer_id'] ?? null, $this->form['team_leader_id'] ?? null, $this->form['external_sales_id'] ?? null]),
            'lists' => [
                'quote_type' => $this->lookup('quote_type'), 'industry' => $this->lookup('industry'),
                'trade_type' => $this->lookup('quote_trade_type'), 'order_type' => $this->lookup('quote_order_type'),
                'mode' => $this->lookup('quote_mode_of_enquiry'), 'submission' => $this->lookup('quote_submission_type'),
                'lost_reason' => $this->lookup('quote_lost_reason'), 'status' => $this->lookup('quote_status'),
                'yes_no' => $this->lookup('quote_yes_no'), 'yes_no_tba' => $this->lookup('quote_yes_no_tba'),
                'currency' => $this->lookup('currency'), 'payment_terms' => $this->lookup('quote_payment_terms'),
                'series' => $this->lookup('quote_series'),
            ],
            'certificationList' => config('fcc_sales.quote_certifications'),
            'paymentTotal' => QuoteService::paymentTermsTotal($this->paymentTerms),
            'daysOverdue' => $this->daysOverdue(),
        ]);
    }

    private function daysOverdue(): int
    {
        if (blank($this->form['due_date'] ?? null)) {
            return 0;
        }
        $end = blank($this->form['submission_date'] ?? null) ? now()->startOfDay() : Carbon::parse($this->form['submission_date']);

        return max(0, (int) Carbon::parse($this->form['due_date'])->diffInDays($end, false));
    }
}

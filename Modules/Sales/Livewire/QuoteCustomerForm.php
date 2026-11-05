<?php

namespace Modules\Sales\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Core\Services\LookupService;
use Modules\Sales\Livewire\Concerns\FormOptions;
use Modules\Sales\Models\QuoteCustomer;
use Modules\Sales\Services\QuoteCustomerService;

/** QuoteCustomerDetails (CR Rev 4.4, 2.1.1): create / view / modify. */
class QuoteCustomerForm extends Component
{
    use FormOptions;

    public ?int $quoteCustomerId = null;

    public bool $readOnly = false;

    /** @var array<string, mixed> */
    public array $form = [
        'name' => '', 'location' => '', 'category_id' => '', 'customer_type_id' => '', 'trade_type_id' => '',
        'industry_id' => '', 'geo_location_id' => '', 'is_active' => true,
    ];

    /** @var array<int, array<string, mixed>> */
    public array $contacts = [];

    public function mount(?QuoteCustomer $quoteCustomer = null): void
    {
        if ($quoteCustomer === null || ! $quoteCustomer->exists) {
            Gate::authorize('sales.quote-customers.create');
            $this->addContact();

            return;
        }

        Gate::authorize('sales.quote-customers.view');
        $this->quoteCustomerId = $quoteCustomer->id;
        $this->readOnly = Gate::denies('sales.quote-customers.update');
        foreach (array_keys($this->form) as $field) {
            $this->form[$field] = $quoteCustomer->{$field} ?? '';
        }
        $this->form['is_active'] = $quoteCustomer->is_active;
        $this->contacts = $quoteCustomer->contacts->map->only(['name', 'designation', 'mobile', 'email', 'function'])->all();
    }

    /** Customer type list follows the chosen category (comboBoxfillcategorychk). */
    public function updatedFormCategoryId(): void
    {
        if ($this->quoteCustomerId !== null) {
            // Category cannot change after creation (2.1.1); ignore any attempt.
            $this->form['category_id'] = QuoteCustomer::findOrFail($this->quoteCustomerId)->category_id;

            return;
        }
        $this->form['customer_type_id'] = '';
    }

    public function addContact(): void
    {
        $this->contacts[] = ['name' => '', 'designation' => '', 'mobile' => '', 'email' => '', 'function' => ''];
    }

    public function removeContact(int $index): void
    {
        unset($this->contacts[$index]);
        $this->contacts = array_values($this->contacts);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'form.name' => ['required', 'string', 'max:100',
                Rule::unique('quote_customers', 'name')->where('location', $this->form['location'])->ignore($this->quoteCustomerId)],
            'form.location' => ['required', 'string', 'max:60'],
            'form.category_id' => [$this->quoteCustomerId ? 'nullable' : 'required', 'integer'],
            'form.customer_type_id' => ['required', 'integer', Rule::in(array_keys($this->typesForCategory()))],
            'form.trade_type_id' => ['nullable', 'integer'],
            'form.industry_id' => ['nullable', 'integer'],
            'form.geo_location_id' => ['nullable', 'integer'],
            'form.is_active' => ['boolean'],
            'contacts' => ['required', 'array', 'min:1'],
            'contacts.*.name' => ['required', 'string', 'max:60'],
            'contacts.*.designation' => ['nullable', 'string', 'max:60'],
            'contacts.*.mobile' => ['nullable', 'string', 'max:30'],
            'contacts.*.email' => ['nullable', 'email', 'max:100'],
            'contacts.*.function' => ['nullable', 'string', 'max:60'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'form.name.unique' => 'A quote customer with this name and location already exists.',
            'contacts.required' => 'Add at least one contact person.',
            'contacts.min' => 'Add at least one contact person.',
            'contacts.*.name.required' => 'Each contact needs a name.',
            'form.customer_type_id.in' => 'Choose a customer type of the selected category.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['form.name' => 'quote customer name', 'form.location' => 'location', 'form.category_id' => 'category', 'form.customer_type_id' => 'customer type'];
    }

    public function save(QuoteCustomerService $service)
    {
        abort_if($this->readOnly, 403);
        $validated = $this->validate();
        $data = $this->nullEmpty($validated['form']);
        $data['is_active'] = (bool) $this->form['is_active'];
        $contacts = array_map(fn ($c) => $this->nullEmpty($c), $validated['contacts']);

        if ($this->quoteCustomerId === null) {
            Gate::authorize('sales.quote-customers.create');
            $qc = $service->create($data, $contacts, auth()->user());
            session()->flash('status', "Quote customer {$qc->code} created.");
        } else {
            Gate::authorize('sales.quote-customers.update');
            $qc = $service->update(QuoteCustomer::findOrFail($this->quoteCustomerId), $data, $contacts, auth()->user());
            session()->flash('status', "Quote customer {$qc->code} saved.");
        }

        return $this->redirectRoute('sales.quote-customers.index');
    }

    /** Customer types of the chosen category (quote_customer_type meta "category"). @return array<int, string> */
    private function typesForCategory(): array
    {
        $category = (string) $this->form['category_id'];
        if ($this->quoteCustomerId !== null && $category === '') {
            $category = (string) QuoteCustomer::find($this->quoteCustomerId)?->category_id;
        }
        $categories = app(LookupService::class)->metaField('quote_customer_type', 'category');
        $names = $this->lookup('quote_customer_type');

        return array_filter($names, fn ($name, $id) => ($categories[$id] ?? '') === $category, ARRAY_FILTER_USE_BOTH);
    }

    public function render(): View
    {
        $qc = $this->quoteCustomerId ? QuoteCustomer::with('customer')->find($this->quoteCustomerId) : null;

        return view('sales::livewire.quote-customer-form', [
            'qc' => $qc,
            'categories' => $this->lookup('quote_customer_category'),
            'types' => $this->typesForCategory(),
            'tradeTypes' => $this->lookup('quote_trade_type'),
            'industries' => $this->lookup('industry'),
            'geoLocations' => $this->lookup('quote_geo_location'),
        ]);
    }
}

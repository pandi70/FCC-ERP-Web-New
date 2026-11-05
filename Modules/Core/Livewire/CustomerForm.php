<?php

namespace Modules\Core\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Core\Models\Customer;
use Modules\Core\Services\CustomerService;

class CustomerForm extends Component
{
    public ?int $customerId = null;

    public ?string $code = null;

    public bool $readOnly = false;

    /** @var array<string, mixed> */
    public array $form = [
        'company_name' => '', 'address1' => '', 'address2' => '', 'city' => '', 'state' => '',
        'pincode' => '', 'country' => 'India', 'phone1' => '', 'phone2' => '', 'fax' => '',
        'email' => '', 'website' => '', 'category' => '', 'pan' => '', 'gst' => '',
        'customer_since' => '', 'is_active' => true,
    ];

    /** @var array<int, array<string, mixed>> */
    public array $contacts = [];

    public function mount(?Customer $customer = null): void
    {
        if ($customer === null || ! $customer->exists) {
            Gate::authorize('core.customers.create');
            $this->form['customer_since'] = now()->toDateString();

            return;
        }

        Gate::authorize('core.customers.view');
        $this->readOnly = Gate::denies('core.customers.update');

        $this->customerId = $customer->id;
        $this->code = $customer->code;
        foreach (array_keys($this->form) as $field) {
            $this->form[$field] = $customer->{$field} ?? '';
        }
        $this->form['customer_since'] = $customer->customer_since?->toDateString() ?? '';
        $this->form['is_active'] = $customer->is_active;

        $this->contacts = $customer->contacts()->orderBy('id')->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'designation' => $c->designation, 'email' => $c->email, 'phone' => $c->phone])
            ->all();
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'form.company_name' => ['required', 'string', 'max:200'],
            'form.address1' => ['nullable', 'string', 'max:255'],
            'form.address2' => ['nullable', 'string', 'max:255'],
            'form.city' => ['nullable', 'string', 'max:80'],
            'form.state' => ['nullable', 'string', 'max:80'],
            'form.pincode' => ['nullable', 'string', 'max:15'],
            'form.country' => ['nullable', 'string', 'max:80'],
            'form.phone1' => ['nullable', 'string', 'max:40'],
            'form.phone2' => ['nullable', 'string', 'max:40'],
            'form.fax' => ['nullable', 'string', 'max:40'],
            'form.email' => ['nullable', 'email', 'max:150'],
            'form.website' => ['nullable', 'string', 'max:150'],
            'form.category' => ['nullable', 'string', 'max:60'],
            // Indian PAN: 5 letters, 4 digits, 1 letter. GSTIN: state code + PAN + entity + Z + check.
            'form.pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'form.gst' => ['nullable', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'form.customer_since' => ['nullable', 'date'],
            'form.is_active' => ['boolean'],
            'contacts' => ['array'],
            'contacts.*.name' => ['required', 'string', 'max:120'],
            'contacts.*.designation' => ['nullable', 'string', 'max:120'],
            'contacts.*.email' => ['nullable', 'email', 'max:150'],
            'contacts.*.phone' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'form.pan.regex' => 'PAN must look like ABCDE1234F.',
            'form.gst.regex' => 'GST number must be 15 characters, e.g. 33ABCDE1234F1Z5.',
            'contacts.*.name.required' => 'Each contact needs a name.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['form.company_name' => 'company name', 'form.customer_since' => 'customer since'];
    }

    public function addContact(): void
    {
        $this->contacts[] = ['id' => null, 'name' => '', 'designation' => '', 'email' => '', 'phone' => ''];
    }

    public function removeContact(int $index): void
    {
        unset($this->contacts[$index]);
        $this->contacts = array_values($this->contacts);
    }

    public function save(CustomerService $service)
    {
        abort_if($this->readOnly, 403);

        // Upper-case tax ids so "abcde1234f" is accepted and stored consistently.
        $this->form['pan'] = strtoupper(trim((string) $this->form['pan']));
        $this->form['gst'] = strtoupper(trim((string) $this->form['gst']));

        $validated = $this->validate();
        $data = collect($validated['form'])->map(fn ($v) => $v === '' ? null : $v)->all();
        $data['is_active'] = (bool) $this->form['is_active'];
        $contacts = $validated['contacts'] ?? [];
        foreach ($contacts as $i => $row) {
            $contacts[$i]['id'] = $this->contacts[$i]['id'] ?? null;
        }

        if ($this->customerId === null) {
            Gate::authorize('core.customers.create');
            $customer = $service->create($data, $contacts, auth()->user());
            session()->flash('status', "Customer {$customer->code} created.");
        } else {
            Gate::authorize('core.customers.update');
            $customer = $service->update(Customer::findOrFail($this->customerId), $data, $contacts, auth()->user());
            session()->flash('status', "Customer {$customer->code} saved.");
        }

        return $this->redirectRoute('core.customers.index');
    }

    public function render(): View
    {
        return view('core::livewire.customer-form');
    }
}

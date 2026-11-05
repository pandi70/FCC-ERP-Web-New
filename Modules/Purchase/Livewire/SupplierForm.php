<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\SupplierService;

/**
 * Supplier master (desktop SupplierMaster): basic details, address and communication, contacts,
 * default commercial terms and statutory / banking details. The code comes from the name.
 */
class SupplierForm extends Component
{
    #[Locked]
    public ?int $supplierId = null;

    public bool $readOnly = false;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<array<string, string>> */
    public array $contacts = [];

    public function mount(?Supplier $supplier = null): void
    {
        Gate::authorize('purchase.suppliers.view');
        $this->readOnly = ! Gate::allows('purchase.suppliers.manage');
        $this->supplierId = $supplier?->id;
        $this->form = $supplier
            ? collect($supplier->toArray())->except(['id', 'code', 'created_by_code', 'extra', 'created_at', 'updated_at', 'contacts'])
                ->map(fn ($v) => is_bool($v) ? $v : (string) ($v ?? ''))->all()
            : ['classification' => 'general', 'status' => 'active', 'is_approved' => false, 'is_inactive' => false, 'end_user_details_required' => false, 'country' => 'India'];
        if (isset($this->form['last_audit_date']) && $this->form['last_audit_date'] !== '') {
            $this->form['last_audit_date'] = substr($this->form['last_audit_date'], 0, 10);
        }
        $this->contacts = $supplier ? $supplier->contacts->map(fn ($c) => ['name' => $c->name, 'designation' => (string) $c->designation, 'mobile' => (string) $c->mobile, 'email' => (string) $c->email])->all()
            : [['name' => '', 'designation' => '', 'mobile' => '', 'email' => '']];
    }

    public function addContact(): void
    {
        $this->contacts[] = ['name' => '', 'designation' => '', 'mobile' => '', 'email' => ''];
    }

    public function removeContact(int $i): void
    {
        unset($this->contacts[$i]);
        $this->contacts = array_values($this->contacts);
    }

    public function save(SupplierService $service)
    {
        abort_if($this->readOnly, 403);
        Gate::authorize('purchase.suppliers.manage');
        $text = fn (int $max, bool $required = false) => [$required ? 'required' : 'nullable', 'string', "max:{$max}"];
        $pct = ['nullable', 'numeric', 'min:0', 'max:100'];
        $validated = $this->validate([
            'form.name' => $text(150, true), 'form.address' => $text(255, true), 'form.city' => $text(60, true), 'form.state' => $text(60),
            'form.country' => $text(40), 'form.pincode' => $text(10), 'form.phone' => $text(40), 'form.mobile' => $text(40),
            'form.email' => ['nullable', 'email', 'max:150'], 'form.website' => $text(150),
            'form.classification' => ['required', 'in:'.implode(',', array_keys(config('fcc_purchase.supplier_classes')))],
            'form.status' => ['required', 'in:'.implode(',', array_keys(config('fcc_purchase.supplier_statuses')))],
            'form.is_approved' => ['boolean'], 'form.is_inactive' => ['boolean'], 'form.end_user_details_required' => ['boolean'],
            'form.min_order_value' => ['nullable', 'numeric', 'min:0'], 'form.scope' => $text(255), 'form.last_audit_date' => ['nullable', 'date'],
            'form.gst_no' => $text(20), 'form.pan_no' => $text(12), 'form.cin_no' => $text(25), 'form.hsn_code' => $text(20),
            'form.price_basis_id' => ['nullable', 'integer'], 'form.price_basis_location' => $text(40), 'form.payment_terms_id' => ['nullable', 'integer'],
            'form.insurance_id' => ['nullable', 'integer'], 'form.freight_id' => ['nullable', 'integer'], 'form.packing_id' => ['nullable', 'integer'],
            'form.freight_forwarder' => $text(60), 'form.despatch_instruction' => $text(150), 'form.special_instruction' => $text(150), 'form.place_of_delivery' => $text(60),
            'form.cgst' => $pct, 'form.sgst' => $pct, 'form.igst' => $pct,
            'form.bank_name' => $text(100), 'form.account_no' => $text(40), 'form.account_type' => $text(30), 'form.ifsc_code' => $text(20),
            'form.swift_code' => $text(20), 'form.bank_address' => $text(255),
            'contacts' => ['required', 'array', 'min:1'], 'contacts.*.name' => $text(100, true), 'contacts.*.designation' => $text(100),
            'contacts.*.mobile' => $text(40), 'contacts.*.email' => ['nullable', 'email', 'max:150'],
        ], ['contacts.required' => 'Contacts details should not be empty.'], ['form.name' => 'supplier name', 'contacts.*.name' => 'contact name']);

        $data = array_map(fn ($v) => $v === '' ? null : $v, $validated['form']);
        $supplier = $service->save($this->supplierId ? Supplier::findOrFail($this->supplierId) : null, $data, $validated['contacts'], auth()->user());
        session()->flash('status', "Supplier {$supplier->code} saved.");

        return $this->redirectRoute('purchase.suppliers.edit', $supplier);
    }

    public function render(LookupService $lookups): View
    {
        $supplier = $this->supplierId ? Supplier::find($this->supplierId) : null;

        return view('purchase::livewire.supplier-form', [
            'supplier' => $supplier,
            'priceBases' => $lookups->options('price_basis'), 'paymentTerms' => $lookups->options('payment_terms'), 'charges' => $lookups->options('misc_expense'),
        ]);
    }
}

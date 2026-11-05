<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Models\SupplierPrice;
use Modules\Purchase\Services\SupplierService;

/** One supplier price and lead time for a part number (desktop suppriceandleadtime). */
class PriceForm extends Component
{
    #[Locked]
    public ?int $priceId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(?SupplierPrice $price = null): void
    {
        Gate::authorize('purchase.suppliers.manage');
        $this->priceId = $price?->id;
        $this->form = $price
            ? collect($price->only(['supplier_id', 'part_number', 'unit_price', 'mc_price', 'hss_price', 'rate_per_kg', 'weight', 'currency_id', 'pattern_no',
                'lead_time_days', 'pouring_lead_days', 'transit_lead_days', 'quote_ref']))->map(fn ($v) => (string) ($v ?? ''))->all()
                + ['effective_from' => (string) $price->effective_from?->format('Y-m-d'), 'quote_date' => (string) $price->quote_date?->format('Y-m-d'), 'valid_till' => (string) $price->valid_till?->format('Y-m-d')]
            : ['supplier_id' => (string) request()->query('supplier', ''), 'part_number' => (string) request()->query('part', ''), 'currency_id' => '1', 'effective_from' => now()->toDateString()];
    }

    public function save(SupplierService $service)
    {
        Gate::authorize('purchase.suppliers.manage');
        $money = ['nullable', 'numeric', 'min:0'];
        $days = ['nullable', 'integer', 'min:0', 'max:3650'];
        $validated = $this->validate([
            'form.supplier_id' => ['required', 'integer', 'exists:pur_suppliers,id',
                Rule::unique('pur_supplier_prices', 'supplier_id')->where('part_number', $this->form['part_number'] ?? '')->ignore($this->priceId)],
            'form.part_number' => ['required', 'string', 'max:60', 'exists:bom_part_numbers,part_number'],
            'form.unit_price' => ['required', 'numeric', 'gt:0'], 'form.mc_price' => $money, 'form.hss_price' => $money, 'form.rate_per_kg' => $money, 'form.weight' => $money,
            'form.currency_id' => ['required', 'integer'], 'form.pattern_no' => ['nullable', 'string', 'max:40'],
            'form.lead_time_days' => $days, 'form.pouring_lead_days' => $days, 'form.transit_lead_days' => $days,
            'form.effective_from' => ['nullable', 'date'], 'form.quote_ref' => ['nullable', 'string', 'max:50'], 'form.quote_date' => ['nullable', 'date'],
            'form.valid_till' => ['nullable', 'date', 'after_or_equal:form.effective_from'],
        ], [
            'form.supplier_id.unique' => 'Already part number mapped with the selected supplier; modify that price instead.',
            'form.part_number.exists' => 'Invalid part number: not in the part number master.',
        ], ['form.supplier_id' => 'supplier', 'form.part_number' => 'part number', 'form.unit_price' => 'unit price']);

        $service->savePrice($this->priceId ? SupplierPrice::findOrFail($this->priceId) : null, array_map(fn ($v) => $v === '' ? null : $v, $validated['form']), auth()->user());
        session()->flash('status', 'Supplier price saved.');

        return $this->redirectRoute('purchase.prices.index');
    }

    public function render(LookupService $lookups): View
    {
        $part = trim((string) ($this->form['part_number'] ?? ''));

        return view('purchase::livewire.price-form', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all(),
            'currencies' => $lookups->metaField('currency', 'code'),
            'partRow' => $part === '' ? null : DB::table('bom_part_numbers')->where('part_number', $part)->first(['description', 'uom']),
        ]);
    }
}

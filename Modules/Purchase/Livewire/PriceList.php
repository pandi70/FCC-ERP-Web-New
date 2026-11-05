<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\SupplierPrice;

/** Supplier price & lead time (desktop suppriceandleadtime, VenInvPartMaster). */
class PriceList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('purchase.suppliers.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(LookupService $lookups): View
    {
        $term = trim($this->search);
        $prices = SupplierPrice::query()->with('supplier:id,code,name')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('part_number', 'like', "%{$term}%")
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))))
            ->orderBy('part_number')->paginate(50);
        $descriptions = DB::table('bom_part_numbers')->whereIn('part_number', $prices->pluck('part_number'))->pluck('description', 'part_number');

        return view('purchase::livewire.price-list', ['prices' => $prices, 'descriptions' => $descriptions, 'currencies' => $lookups->metaField('currency', 'code')]);
    }
}

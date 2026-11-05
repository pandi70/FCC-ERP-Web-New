<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Purchase\Models\Supplier;

/** Supplier master list (desktop SupplierMaster grid). */
class SupplierList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $filter = 'all';

    public function mount(): void
    {
        Gate::authorize('purchase.suppliers.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'filter'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $suppliers = Supplier::query()->search($this->search)
            ->when($this->filter === 'approved', fn ($q) => $q->where('is_approved', true)->where('is_inactive', false)->where('status', 'active'))
            ->when($this->filter === 'pending', fn ($q) => $q->where('is_approved', false)->where('is_inactive', false))
            ->when($this->filter === 'inactive', fn ($q) => $q->where(fn ($w) => $w->where('is_inactive', true)->orWhere('status', '!=', 'active')))
            ->withCount('prices')->orderBy('name')->paginate(50);

        return view('purchase::livewire.supplier-list', ['suppliers' => $suppliers]);
    }
}

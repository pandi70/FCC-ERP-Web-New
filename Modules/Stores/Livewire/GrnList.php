<?php

namespace Modules\Stores\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Stores\Models\Grn;

/** Goods Receipt Notes of the unit (desktop Stores GRN). */
class GrnList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('stores.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = Grn::query()->inCurrentUnit()->withCount('lines')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('grn_no', 'like', "%{$term}%")->orWhere('po_no', 'like', "%{$term}%")
                ->orWhere('supplier_name', 'like', "%{$term}%")->orWhere('invoice_no', 'like', "%{$term}%")
                ->orWhereHas('lines', fn ($l) => $l->where('part_number', 'like', "%{$term}%"))))
            ->when($this->status !== '', fn ($q) => $q->where('status', (int) $this->status))
            ->orderByDesc('grn_date')->orderByDesc('id')->paginate(25);

        return view('stores::livewire.grn-list', ['rows' => $rows, 'statuses' => config('fcc_stores.grn_statuses')]);
    }
}

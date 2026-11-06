<?php

namespace Modules\Quality\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Stores\Models\Grn;

/** GRNs for Quality: those awaiting inspection first (desktop Quality GRN / GAN list). */
class InspectionList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $show = 'pending';

    public function mount(): void
    {
        Gate::authorize('quality.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'show'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = Grn::query()->inCurrentUnit()->withCount('lines')
            ->when($this->show === 'pending', fn ($q) => $q->where('status', Grn::AWAITING_QA))
            ->when($this->show === 'quarantine', fn ($q) => $q->whereHas('lines', fn ($l) => $l->where('qty_quarantine', '>', 0)))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('grn_no', 'like', "%{$term}%")->orWhere('po_no', 'like', "%{$term}%")->orWhere('supplier_name', 'like', "%{$term}%")
                ->orWhereHas('lines', fn ($l) => $l->where('part_number', 'like', "%{$term}%")->orWhere('batch_no', 'like', "%{$term}%"))))
            ->orderByDesc('grn_date')->orderByDesc('id')->paginate(25);

        return view('quality::livewire.inspection-list', ['rows' => $rows]);
    }
}

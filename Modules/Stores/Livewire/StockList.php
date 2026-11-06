<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** View Stock (desktop StockView): balance and value per part number. */
class StockList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public bool $all = false;

    public function mount(): void
    {
        Gate::authorize('stores.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'all'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $term = trim($this->search);
        $query = DB::table('str_stock as s')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 's.part_number')->where('s.unit', app(UnitContext::class)->id())
            ->when(! $this->all, fn ($q) => $q->where('s.on_hand', '>', 0))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('s.part_number', 'like', "%{$term}%")->orWhere('p.description', 'like', "%{$term}%")));

        return view('stores::livewire.stock-list', [
            'total' => (clone $query)->selectRaw('SUM(s.on_hand * s.unit_value) as v')->value('v'),
            'rows' => $query->orderBy('s.part_number')->select('s.*', 'p.description', 'p.uom')->paginate(50),
        ]);
    }
}

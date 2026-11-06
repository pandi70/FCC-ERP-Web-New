<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Product Ledger: every stock movement of a part number with the running balance. */
class ProductLedger extends Component
{
    use WithPagination;

    #[Url]
    public string $part = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        Gate::authorize('stores.view');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $part = trim($this->part);
        $rows = DB::table('str_stock_movements')->where('unit', app(UnitContext::class)->id())
            ->when($part !== '', fn ($q) => $q->where('part_number', 'like', "%{$part}%"))
            ->when($this->from !== '', fn ($q) => $q->where('moved_on', '>=', $this->from))
            ->when($this->to !== '', fn ($q) => $q->where('moved_on', '<=', $this->to))
            ->orderByDesc('moved_on')->orderByDesc('id')->paginate(50);

        return view('stores::livewire.product-ledger', ['rows' => $rows, 'types' => config('fcc_stores.movement_types')]);
    }
}

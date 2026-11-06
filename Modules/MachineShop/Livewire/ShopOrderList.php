<?php

namespace Modules\MachineShop\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ShopOrderList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('machineshop.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = DB::table('ms_shop_orders as o')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'o.part_number')->where('o.unit', app(UnitContext::class)->id())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('o.order_no', 'like', "%{$term}%")->orWhere('o.part_number', 'like', "%{$term}%")->orWhere('o.serial_no', 'like', "%{$term}%")))
            ->orderByDesc('o.order_date')->orderByDesc('o.id')->select('o.*', 'p.description')->paginate(25);

        return view('machineshop::livewire.shop-order-list', ['rows' => $rows]);
    }
}

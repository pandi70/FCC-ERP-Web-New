<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Stores\Services\DcService;

class DcList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $type = '';

    public function mount(): void
    {
        Gate::authorize('stores.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = DB::table('str_dcs as d')->where('d.unit', app(UnitContext::class)->id())->when($this->type !== '', fn ($q) => $q->where('d.dc_type', $this->type))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('d.dc_no', 'like', "%{$term}%")->orWhere('d.supplier_name', 'like', "%{$term}%")->orWhere('d.po_no', 'like', "%{$term}%")->orWhere('d.grn_no', 'like', "%{$term}%")))
            ->selectRaw('d.*, (SELECT SUM(l.qty) FROM str_dc_lines l WHERE l.dc_id = d.id) as sent, (SELECT SUM(l.returned_qty + l.grn_qty * l.input_per_output) FROM str_dc_lines l WHERE l.dc_id = d.id) as back')
            ->orderByDesc('d.dc_date')->orderByDesc('d.id')->paginate(25);

        return view('stores::livewire.dc-list', ['rows' => $rows, 'types' => DcService::TYPES]);
    }
}

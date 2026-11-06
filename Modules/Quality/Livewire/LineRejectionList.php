<?php

namespace Modules\Quality\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class LineRejectionList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('quality.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = DB::table('str_line_rejections as r')->leftJoin('pur_suppliers as s', 's.id', '=', 'r.supplier_id')->where('r.unit', app(UnitContext::class)->id())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('r.lr_no', 'like', "%{$term}%")->orWhere('r.part_number', 'like', "%{$term}%")->orWhere('r.iss_no', 'like', "%{$term}%")))
            ->orderByRaw('r.qa_on IS NOT NULL')->orderByDesc('r.lr_date')->orderByDesc('r.id')->select('r.*', 's.name as supplier')->paginate(25);

        return view('quality::livewire.line-rejection-list', ['rows' => $rows]);
    }
}

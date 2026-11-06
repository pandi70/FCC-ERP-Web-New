<?php

namespace Modules\Mrp\Livewire;

use App\Support\UnitContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Indents: the net quantity Purchase must buy for each part. */
class IndentList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('mrp.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    private function query(): Builder
    {
        $term = trim($this->search);

        return DB::table('mrp_indents as i')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'i.part_number')->where('i.unit', app(UnitContext::class)->id())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('i.part_number', 'like', "%{$term}%")->orWhere('p.description', 'like', "%{$term}%")->orWhere('i.last_supplier', 'like', "%{$term}%")))
            ->orderByRaw('i.need_by IS NULL')->orderBy('i.need_by')->orderBy('i.part_number')->select('i.*', 'p.description', 'p.uom');
    }

    public function export(): StreamedResponse
    {
        Gate::authorize('mrp.view');
        $rows = $this->query()->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Part Number', 'Description', 'UOM', 'Type', 'Demand', 'Stock', 'Under Inspection', 'Ordered', 'Indent Qty', 'Need By', 'Lead Days', 'Last Supplier'], ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, [$r->part_number, $r->description, $r->uom, $r->part_type, $r->demand, $r->stock, $r->inspection_qty, $r->ordered_qty, $r->qty, $r->need_by, $r->lead_days, $r->last_supplier], ',', '"', '');
            }
            fclose($out);
        }, 'MRP-Indents-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(): View
    {
        return view('mrp::livewire.indents', ['rows' => $this->query()->paginate(50)]);
    }
}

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

/** Shortage report: what each serial lacks and what covers it (desktop Shortages). */
class ShortageList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $show = 'short';

    public function mount(): void
    {
        Gate::authorize('mrp.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'show'], true)) {
            $this->resetPage();
        }
    }

    private function query(): Builder
    {
        $term = trim($this->search);

        return DB::table('mrp_shortages as s')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 's.part_number')->where('s.unit', app(UnitContext::class)->id())
            ->when($this->show === 'short', fn ($q) => $q->where('s.shortage', '>', 0))
            ->when($this->show === 'order', fn ($q) => $q->where('s.to_order', '>', 0))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('s.part_number', 'like', "%{$term}%")->orWhere('s.serial_no', 'like', "%{$term}%")->orWhere('s.wo_no', 'like', "%{$term}%")->orWhere('p.description', 'like', "%{$term}%")))
            ->orderBy('s.plan_date')->orderBy('s.serial_no')->orderBy('s.id')->select('s.*', 'p.description', 'p.uom');
    }

    public function export(): StreamedResponse
    {
        Gate::authorize('mrp.view');
        $rows = $this->query()->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['WO Number', 'Serial Number', 'BOM', 'Part Number', 'Description', 'UOM', 'Type', 'Tree', 'Plan Date', 'Required', 'Allocated', 'Shortage', 'Under Inspection', 'Ordered', 'To Order', 'Cover'], ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, [$r->wo_no, $r->serial_no, $r->bom_no, $r->part_number, $r->description, $r->uom, $r->part_type, $r->tree_no, $r->plan_date, $r->required, $r->allocated, $r->shortage, $r->inspection_qty, $r->ordered_qty, $r->to_order, $r->references], ',', '"', '');
            }
            fclose($out);
        }, 'MRP-Shortages-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(): View
    {
        return view('mrp::livewire.shortages', ['rows' => $this->query()->paginate(50)]);
    }
}

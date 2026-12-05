<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Bom\Services\CostBookService;

/** The standard cost book (old StdCostBook): standard valve costs by size, class, seat bore, trim and body material. */
class CostBook extends Component
{
    public string $size = '';

    public string $rating = '';

    public bool $showForm = false;

    public ?int $editing = null;

    /** @var array<string, string> */
    public array $cost = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('bom.cost.view');
    }

    public function create(): void
    {
        Gate::authorize('bom.cost.edit');
        $this->resetErrorBag();
        $this->cost = array_fill_keys(array_keys(CostBookService::KEYS), '') + array_fill_keys(array_map(fn ($m) => "cost_{$m}", array_keys(config('fcc_bom_trim.cost_materials'))), '');
        $this->editing = null;
        $this->showForm = true;
        $this->notice = '';
    }

    public function edit(int $id): void
    {
        Gate::authorize('bom.cost.edit');
        $this->resetErrorBag();
        $row = (array) (DB::table('bom_std_costs')->find($id) ?? abort(404));
        $this->cost = [];
        foreach (array_keys(CostBookService::KEYS) as $k) {
            $this->cost[$k] = (string) $row[$k];
        }
        foreach (array_keys(config('fcc_bom_trim.cost_materials')) as $m) {
            $this->cost["cost_{$m}"] = $row["cost_{$m}"] === null ? '' : (string) (float) $row["cost_{$m}"];
        }
        $this->editing = $id;
        $this->showForm = true;
        $this->notice = '';
    }

    public function save(CostBookService $book): void
    {
        Gate::authorize('bom.cost.edit');
        $this->resetErrorBag();
        $book->save($this->editing, $this->cost, auth()->user());
        $this->notice = "Cost for {$this->cost['valve_size']}\" {$this->cost['rating']} saved.";
        $this->reset('showForm', 'editing', 'cost');
    }

    public function delete(int $id, CostBookService $book): void
    {
        Gate::authorize('bom.cost.edit');
        $book->delete($id);
        $this->notice = 'Cost removed.';
        $this->reset('showForm', 'editing', 'cost');
    }

    public function cancel(): void
    {
        $this->resetErrorBag();
        $this->reset('showForm', 'editing', 'cost');
    }

    public function render(): View
    {
        $rows = DB::table('bom_std_costs')->when($this->size !== '', fn ($q) => $q->where('valve_size', $this->size))->when($this->rating !== '', fn ($q) => $q->where('rating', $this->rating))->get()
            ->sortBy(fn ($r) => sprintf('%08.3f|%s|%s', (float) $r->valve_size, $r->rating, $r->seat_bore))->values();

        return view('bom::livewire.cost-book', [
            'rows' => $rows,
            'sizes' => DB::table('bom_std_costs')->distinct()->pluck('valve_size')->sortBy(fn ($v) => (float) $v)->values(),
            'ratings' => DB::table('bom_std_costs')->distinct()->orderBy('rating')->pluck('rating'),
            'keys' => CostBookService::KEYS,
            'materials' => config('fcc_bom_trim.cost_materials'),
        ]);
    }
}

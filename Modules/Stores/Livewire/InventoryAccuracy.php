<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Json;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Stores\Services\PartSearch;
use Modules\Stores\Services\StockDocService;
use Modules\Stores\Services\StockService;

/** Inventory Accuracy (desktop Stock Accuracy): set stock to the physical count. */
class InventoryAccuracy extends Component
{
    use WithPagination;

    public string $part = '';

    public string $counted = '';

    public string $remarks = '';

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('stores.view');
    }

    #[Json]
    public function searchParts(string $term, string $by = 'number'): array
    {
        return app(PartSearch::class)->search($term, $by);
    }

    public function save(StockDocService $docs): void
    {
        Gate::authorize('stores.adjust');
        $this->validate(['part' => ['required', 'string'], 'counted' => ['required', 'numeric'], 'remarks' => ['required', 'string', 'max:300']], [], ['part' => 'part number', 'counted' => 'store stock']);
        $adj = $docs->adjust(app(UnitContext::class)->id(), $this->part, (float) $this->counted, $this->remarks, auth()->user());
        $this->notice = "{$adj->adj_no} saved: stock of {$adj->part_number} updated.";
        [$this->part, $this->counted, $this->remarks] = ['', '', ''];
    }

    public function render(): View
    {
        $unit = app(UnitContext::class)->id();
        $stock = app(StockService::class);

        return view('stores::livewire.inventory-accuracy', ['system' => trim($this->part) === '' ? null : $stock->balance($unit, trim($this->part)),
            'rows' => DB::table('str_adjustments')->where('unit', $unit)->orderByDesc('id')->paginate(25)]);
    }
}

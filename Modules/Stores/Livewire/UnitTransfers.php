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
use Modules\Stores\Services\UnitTransferService;

/** Internal Unit Stock Transfer: the sending unit raises it, the receiving unit accepts or refuses it. */
class UnitTransfers extends Component
{
    use WithPagination;

    public string $part = '';

    public string $qty = '';

    public string $toUnit = '';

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

    public function save(UnitTransferService $service): void
    {
        Gate::authorize('stores.adjust');
        $this->validate(['part' => ['required', 'string'], 'qty' => ['required', 'numeric'], 'toUnit' => ['required', 'integer'], 'remarks' => ['required', 'string', 'max:300']], [], ['part' => 'part number', 'qty' => 'quantity', 'toUnit' => 'to unit']);
        $t = $service->raise(app(UnitContext::class)->id(), (int) $this->toUnit, $this->part, (float) $this->qty, $this->remarks, auth()->user());
        $this->notice = "{$t->transfer_no} raised: stock has left this unit.";
        [$this->part, $this->qty, $this->remarks] = ['', '', ''];
    }

    public function decide(int $id, bool $accept, UnitTransferService $service): void
    {
        Gate::authorize('stores.approve');
        abort_unless(DB::table('str_unit_transfers')->where('id', $id)->where('to_unit', app(UnitContext::class)->id())->exists(), 404);
        $service->decide($id, $accept, auth()->user());
        $this->notice = $accept ? 'Transfer accepted: stock added to this unit.' : 'Transfer refused: stock is back at the sending unit.';
    }

    public function render(): View
    {
        $unit = app(UnitContext::class)->id();

        return view('stores::livewire.unit-transfers', ['unit' => $unit, 'units' => config('fcc.units'),
            'rows' => DB::table('str_unit_transfers')->where(fn ($q) => $q->where('from_unit', $unit)->orWhere('to_unit', $unit))->orderBy('status')->orderByDesc('id')->paginate(25)]);
    }
}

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

/** End Bits and End Bits Approval: short lengths leave stock once approved. */
class EndBits extends Component
{
    use WithPagination;

    public string $part = '';

    public string $qty = '';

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
        $this->validate(['part' => ['required', 'string'], 'qty' => ['required', 'numeric'], 'remarks' => ['nullable', 'string', 'max:300']], [], ['part' => 'part number', 'qty' => 'end bit quantity']);
        $e = $docs->raiseEndBit(app(UnitContext::class)->id(), $this->part, (float) $this->qty, $this->remarks, auth()->user());
        $this->notice = "{$e->eb_no} raised for approval.";
        [$this->part, $this->qty, $this->remarks] = ['', '', ''];
    }

    public function decide(int $id, bool $approve, StockDocService $docs): void
    {
        Gate::authorize('stores.approve');
        abort_unless(DB::table('str_end_bits')->where('id', $id)->where('unit', app(UnitContext::class)->id())->exists(), 404);
        $docs->decideEndBit($id, $approve, auth()->user());
        $this->notice = $approve ? 'End bit approved: stock reduced.' : 'End bit rejected.';
    }

    public function render(): View
    {
        return view('stores::livewire.end-bits', ['rows' => DB::table('str_end_bits')->where('unit', app(UnitContext::class)->id())->orderBy('status')->orderByDesc('id')->paginate(25)]);
    }
}

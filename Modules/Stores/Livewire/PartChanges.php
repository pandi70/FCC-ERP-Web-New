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

/** Change Part Number and its implementation (desktop Stock Transfer, Stock Transfer Acceptance). */
class PartChanges extends Component
{
    use WithPagination;

    /** @var array<string, string> */
    public array $form = ['from_part' => '', 'to_part' => '', 'from_qty' => '', 'to_qty' => '', 'remarks' => ''];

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
        $this->validate(['form.from_part' => ['required', 'string'], 'form.to_part' => ['required', 'string'], 'form.from_qty' => ['required', 'numeric'], 'form.to_qty' => ['required', 'numeric'], 'form.remarks' => ['required', 'string', 'max:300']],
            [], ['form.from_part' => 'from part number', 'form.to_part' => 'to part number', 'form.from_qty' => 'from quantity', 'form.to_qty' => 'to quantity', 'form.remarks' => 'reason']);
        $c = $docs->raiseChange(app(UnitContext::class)->id(), $this->form['from_part'], $this->form['to_part'], (float) $this->form['from_qty'], (float) $this->form['to_qty'], $this->form['remarks'], auth()->user());
        $this->notice = "{$c->chg_no} raised. Stock moves when it is implemented.";
        $this->form = ['from_part' => '', 'to_part' => '', 'from_qty' => '', 'to_qty' => '', 'remarks' => ''];
    }

    public function implement(int $id, StockDocService $docs): void
    {
        Gate::authorize('stores.approve');
        abort_unless(DB::table('str_part_changes')->where('id', $id)->where('unit', app(UnitContext::class)->id())->exists(), 404);
        $docs->implementChange($id, auth()->user());
        $this->notice = 'Change implemented: stock moved.';
    }

    public function render(): View
    {
        return view('stores::livewire.part-changes', ['rows' => DB::table('str_part_changes')->where('unit', app(UnitContext::class)->id())->orderByRaw('approved_on IS NOT NULL')->orderByDesc('id')->paginate(25)]);
    }
}

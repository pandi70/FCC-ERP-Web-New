<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Stores\Services\FgComponentService;

/** Finish Goods to Components: raise from an assembly order, Stores receives the parts back. */
class FgComponents extends Component
{
    use WithPagination;

    public string $issNo = '';

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int|string, mixed> order line id => quantity back to stock */
    public array $back = [];

    public string $receiveOn = '';

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('stores.view');
        $this->form = ['fg_date' => now()->toDateString(), 'qty' => '', 'remarks' => '', 'cancel_serial' => false];
        $this->receiveOn = now()->toDateString();
    }

    public function updatedIssNo(): void
    {
        $this->back = [];
        foreach ($this->lines() as $l) {
            $this->back[$l->id] = (float) $l->qty_issued;
        }
        $this->form['qty'] = (float) DB::table('str_issue_orders')->where('iss_no', trim($this->issNo))->value('ord_qty') ?: '';
    }

    private function lines()
    {
        return trim($this->issNo) === '' ? collect() : DB::table('str_issue_order_lines')->where('iss_no', trim($this->issNo))->where('qty_issued', '>', 0)->orderBy('sno')->get();
    }

    public function save(FgComponentService $service): void
    {
        Gate::authorize('stores.fg');
        $this->validate(['form.fg_date' => ['required', 'date'], 'form.qty' => ['required', 'numeric'], 'form.remarks' => ['nullable', 'string', 'max:300'], 'back.*' => ['nullable', 'numeric', 'min:0']], [], ['form.fg_date' => 'date', 'form.qty' => 'quantity', 'back.*' => 'quantity']);
        $fg = $service->raise(app(UnitContext::class)->id(), $this->issNo, $this->form, $this->back, auth()->user());
        $this->notice = "{$fg->fg_no} raised. Stock moves when Stores receives it.";
        [$this->issNo, $this->back] = ['', []];
    }

    public function receive(int $id, FgComponentService $service): void
    {
        Gate::authorize('stores.issue');
        abort_unless(DB::table('str_fg_components')->where('id', $id)->where('unit', app(UnitContext::class)->id())->exists(), 404);
        $service->receive($id, $this->receiveOn, auth()->user());
        $this->notice = 'Components received into stock.';
    }

    public function render(): View
    {
        return view('stores::livewire.fg-components', ['lines' => $this->lines(), 'rows' => DB::table('str_fg_components')->where('unit', app(UnitContext::class)->id())->orderByRaw('stores_on IS NOT NULL')->orderByDesc('id')->paginate(25)]);
    }
}

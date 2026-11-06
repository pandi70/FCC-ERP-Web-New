<?php

namespace Modules\Quality\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Stores\Services\DcService;

/** DC Return QA (desktop Ret_DC_QA_Returnable): goods back on a returnable DC enter stock only after this. */
class DcReturnQa extends Component
{
    use WithPagination;

    public ?int $returnId = null;

    public string $qaOn = '';

    public string $remarks = '';

    /** @var array<int|string, array<string, mixed>> return line id => acc, scrap, nrdc */
    public array $qty = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('quality.view');
        $this->qaOn = now()->toDateString();
    }

    private function row(int $id): object
    {
        return DB::table('str_dc_returns')->where('id', $id)->where('unit', app(UnitContext::class)->id())->where('needs_qa', true)->first() ?? abort(404);
    }

    public function open(int $id): void
    {
        $this->returnId = $this->row($id)->id;
        $this->remarks = '';
        $this->qty = [];
        foreach (DB::table('str_dc_return_lines')->where('dc_return_id', $id)->get() as $l) {
            $this->qty[$l->id] = ['acc' => (float) $l->qty, 'scrap' => 0, 'nrdc' => 0];
        }
        $this->resetErrorBag();
    }

    public function save(DcService $service): void
    {
        Gate::authorize('quality.dc-return');
        $this->validate(['qaOn' => ['required', 'date'], 'remarks' => ['nullable', 'string', 'max:300'], 'qty.*.*' => ['nullable', 'numeric', 'min:0']], [], ['qaOn' => 'QA date', 'qty.*.*' => 'quantity']);
        $service->qaReturn($this->row((int) $this->returnId)->id, $this->qaOn, $this->remarks, $this->qty, auth()->user());
        $this->returnId = null;
        $this->notice = 'QA saved: accepted quantity is in stock.';
    }

    public function render(): View
    {
        $unit = app(UnitContext::class)->id();

        return view('quality::livewire.dc-return-qa', [
            'open' => $this->returnId === null ? null : DB::table('str_dc_returns as r')->join('str_dcs as d', 'd.id', '=', 'r.dc_id')->where('r.id', $this->returnId)->first(['r.ret_no', 'r.supplier_dc_no', 'd.dc_no', 'd.supplier_name']),
            'lines' => $this->returnId === null ? collect() : DB::table('str_dc_return_lines as l')->join('str_dc_lines as d', 'd.id', '=', 'l.dc_line_id')->where('l.dc_return_id', $this->returnId)->get(['l.id', 'l.qty', 'd.part_number', 'd.batch_no']),
            'rows' => DB::table('str_dc_returns as r')->join('str_dcs as d', 'd.id', '=', 'r.dc_id')->where('r.unit', $unit)->where('r.needs_qa', true)->orderByRaw('r.qa_on IS NOT NULL')->orderByDesc('r.ret_date')
                ->select('r.*', 'd.dc_no', 'd.supplier_name', 'd.line_rejection_no')->paginate(25),
        ]);
    }
}

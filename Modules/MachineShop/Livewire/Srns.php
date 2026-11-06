<?php

namespace Modules\MachineShop\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\MachineShop\Services\SrnService;

/** Shop Receipt Note: Production raises, Quality decides, Stores receives. */
class Srns extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    /** @var array<string, mixed> */
    public array $raise = ['order_no' => '', 'qty' => '', 'heat_no' => '', 'remarks' => '', 'ret_srn_no' => ''];

    public ?int $srnId = null;

    /** @var array<string, mixed> */
    public array $qa = [];

    public string $storeOn = '';

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('machineshop.view');
        $this->storeOn = now()->toDateString();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    private function unitSrn(int $id): object
    {
        return DB::table('ms_srns')->where('id', $id)->where('unit', app(UnitContext::class)->id())->first() ?? abort(404);
    }

    public function save(SrnService $service): void
    {
        Gate::authorize('machineshop.log');
        $this->validate(['raise.order_no' => ['required', 'string'], 'raise.qty' => ['required', 'numeric'], 'raise.remarks' => ['nullable', 'string', 'max:300']], [], ['raise.order_no' => 'order number', 'raise.qty' => 'SRN quantity']);
        $srn = $service->raise(app(UnitContext::class)->id(), $this->raise, auth()->user());
        $this->raise = ['order_no' => '', 'qty' => '', 'heat_no' => '', 'remarks' => '', 'ret_srn_no' => ''];
        $this->notice = "SRN raised: {$srn->srn_no}.";
    }

    public function open(int $id): void
    {
        $s = $this->unitSrn($id);
        $this->srnId = $s->id;
        $this->qa = ['qa_on' => $s->qa_on ?: now()->toDateString(), 'accepted_qty' => $s->qa_on ? (float) $s->accepted_qty : (float) $s->raised_qty, 'scrap_qty' => (float) $s->scrap_qty, 'nrdc_qty' => (float) $s->nrdc_qty, 'return_qty' => (float) $s->return_qty, 'process_def_qty' => (float) $s->process_def_qty,
            'material_def_qty' => (float) $s->material_def_qty, 'qa_remarks' => (string) $s->qa_remarks, 'return_reason_id' => (string) $s->return_reason_id, 'return_operator_code' => (string) $s->return_operator_code, 'supplier_id' => (string) $s->supplier_id];
        $this->resetErrorBag();
    }

    public function saveQa(SrnService $service): void
    {
        Gate::authorize('machineshop.quality');
        $this->validate(['qa.qa_on' => ['required', 'date'], 'qa.qa_remarks' => ['nullable', 'string', 'max:300']], [], ['qa.qa_on' => 'QA date']);
        $service->quality($this->unitSrn((int) $this->srnId)->id, $this->qa, auth()->user());
        $this->srnId = null;
        $this->notice = 'SRN updated.';
    }

    public function receive(int $id, SrnService $service): void
    {
        Gate::authorize('stores.issue');
        $service->receive($this->unitSrn($id)->id, $this->storeOn, auth()->user());
        $this->notice = 'SRN received into stock.';
    }

    public function render(SrnService $service): View
    {
        $unit = app(UnitContext::class)->id();
        $term = trim($this->search);
        $no = trim((string) $this->raise['order_no']);

        return view('machineshop::livewire.srns', [
            'source' => $no === '' ? null : $service->source($unit, $no), 'open' => $this->srnId ? $this->unitSrn($this->srnId) : null,
            'reasons' => DB::table('ms_return_reasons')->orderBy('reason')->pluck('reason', 'id')->all(), 'employees' => DB::table('employees')->where('resigned', false)->orderBy('name')->pluck('name', 'empcode')->all(),
            'suppliers' => $this->srnId ? DB::table('pur_suppliers')->orderBy('name')->pluck('name', 'id')->all() : [],
            'rows' => DB::table('ms_srns')->where('unit', $unit)->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('srn_no', 'like', "%{$term}%")->orWhere('order_no', 'like', "%{$term}%")->orWhere('part_number', 'like', "%{$term}%")))->orderBy('store_received')->orderByDesc('id')->paginate(25),
        ]);
    }
}

<?php

namespace Modules\Ppc\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Ppc\Services\PpcService;

/** Design Validation Plan (desktop ValidationPlan): tests per serial, their plan dates and report numbers. */
class ValidationPlan extends Component
{
    use WithPagination;

    /** @var array<string, string> */
    public array $request = ['wo_no' => '', 'serial_no' => '', 'test_type' => '', 'test_code' => '', 'requested_by' => 'FCC', 'tpi_scope' => ''];

    public string $search = '';

    public string $state = '';

    /** @var array<int|string, string> */
    public array $planDates = [];

    /** @var array<int|string, string> */
    public array $reports = [];

    /** @var array<int|string, string> */
    public array $refers = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('ppc.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedState(): void
    {
        $this->resetPage();
    }

    private function by(): string
    {
        return auth()->user()->empcode ?: auth()->user()->username;
    }

    public function raise(PpcService $ppc): void
    {
        Gate::authorize('ppc.validation');
        $this->validate(['request.wo_no' => 'required', 'request.serial_no' => 'required', 'request.test_type' => 'required', 'request.test_code' => 'required'], [], ['request.wo_no' => 'WO number', 'request.serial_no' => 'serial number', 'request.test_type' => 'test type', 'request.test_code' => 'test']);
        $ppc->raiseValidation(array_map('trim', $this->request), $this->by());
        $this->reset('request');
        $this->notice = 'Test added to the plan.';
    }

    public function savePlan(int $id, PpcService $ppc): void
    {
        Gate::authorize('ppc.validation');
        $this->resetErrorBag();
        $ppc->planValidation($id, (string) ($this->planDates[$id] ?? ''), $this->by());
        unset($this->planDates[$id]);
        $this->notice = 'Plan date saved.';
    }

    public function saveReport(int $id, PpcService $ppc): void
    {
        Gate::authorize('ppc.validation');
        $this->resetErrorBag();
        $ppc->reportValidation($id, (string) ($this->reports[$id] ?? ''), trim((string) ($this->refers[$id] ?? '')), $this->by());
        unset($this->reports[$id], $this->refers[$id]);
        $this->notice = 'Report saved.';
    }

    public function render(): View
    {
        $term = trim($this->search);

        return view('ppc::livewire.validation-plan', [
            'testTypes' => DB::table('ppc_test_types')->orderBy('code')->pluck('description', 'code')->all(),
            'tests' => DB::table('ppc_test_descriptions')->where('active', true)->when($this->request['test_type'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('type_code', $this->request['test_type'])->orWhereNull('type_code')))->orderBy('description')->pluck('description', 'code')->all(),
            'scopes' => DB::table('ppc_scopes')->orderBy('code')->pluck('description', 'code')->all(),
            'rows' => DB::table('ppc_validations as v')->leftJoin('ppc_test_types as t', 't.code', '=', 'v.test_type')->leftJoin('ppc_test_descriptions as d', 'd.code', '=', 'v.test_code')->leftJoin('ppc_test_responsibilities as r', 'r.code', '=', 'd.responsibility')->leftJoin('ppc_ms5c_reschedules as m', fn ($j) => $j->on('m.wo_no', '=', 'v.wo_no')->on('m.serial_no', '=', 'v.serial_no'))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('v.wo_no', 'like', "%{$term}%")->orWhere('v.serial_no', 'like', "%{$term}%")->orWhere('d.description', 'like', "%{$term}%")))
                ->when($this->state === 'open', fn ($q) => $q->whereNull('v.report_no'))->when($this->state === 'done', fn ($q) => $q->whereNotNull('v.report_no'))
                ->orderByDesc('v.id')->select('v.*', 't.description as type_name', 'd.description as test_name', 'd.ref_doc', 'r.description as responsibility', 'm.ms5c_date')->paginate(25),
        ]);
    }
}

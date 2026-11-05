<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Failure analysis of serial numbers (desktop FailureAnalysis: Pur_FailAnalysis with Pur_Master_FailReason). */
class FailureAnalyses extends Component
{
    use WithPagination;

    #[Url(as: 'wo')]
    public string $woNo = '';

    /** @var array<string, array{reason: string, remarks: string}> serial no => entry */
    public array $entries = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('purchase.orders.view');
    }

    public function updatedWoNo(): void
    {
        $this->entries = [];
        $this->load();
    }

    public function save(): void
    {
        Gate::authorize('purchase.orders.create');
        $this->validate(['entries.*.reason' => ['nullable', 'integer'], 'entries.*.remarks' => ['nullable', 'string', 'max:150']]);
        $by = auth()->user()->empcode ?: auth()->user()->username;
        $saved = 0;
        foreach ($this->entries as $serial => $e) {
            if (($e['reason'] ?? '') === '') {
                DB::table('pur_failure_analyses')->where(['wo_no' => trim($this->woNo), 'serial_no' => $serial])->delete();

                continue;
            }
            DB::table('pur_failure_analyses')->updateOrInsert(['wo_no' => trim($this->woNo), 'serial_no' => $serial],
                ['reason_code' => (int) $e['reason'], 'remarks' => ($e['remarks'] ?? '') ?: null, 'updated_by_code' => $by, 'updated_at' => now(), 'created_at' => now()]);
            $saved++;
        }
        $this->notice = "{$saved} serial number(s) saved.";
    }

    public function render(): View
    {
        $this->load();
        $lines = $this->woNo === '' ? collect() : DB::table('work_order_lines')->join('work_orders', 'work_orders.id', '=', 'work_order_lines.work_order_id')
            ->where('work_orders.wo_no', trim($this->woNo))->orderBy('work_order_lines.item_no')->orderBy('work_order_lines.unit_no')
            ->get(['work_order_lines.serial_no', 'work_order_lines.description', 'work_order_lines.cdd', 'work_order_lines.exworks_date']);

        return view('purchase::livewire.failure-analyses', [
            'lines' => $lines,
            'reasons' => DB::table('pur_fail_reasons')->where('is_active', true)->orderBy('code')->pluck('description', 'code')->all(),
            'recent' => DB::table('pur_failure_analyses')->orderByDesc('updated_at')->limit(15)->get(),
        ]);
    }

    private function load(): void
    {
        if ($this->woNo === '' || $this->entries !== []) {
            return;
        }
        foreach (DB::table('pur_failure_analyses')->where('wo_no', trim($this->woNo))->get() as $f) {
            $this->entries[$f->serial_no] = ['reason' => (string) $f->reason_code, 'remarks' => (string) $f->remarks];
        }
    }
}

<?php

namespace Modules\Assembly\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Assembly\Services\AanService;

/** Desktop Airaanfrml in its three modes: air (Assembly), quality (initial / final inspection, certification pack), stores. */
class Aans extends Component
{
    public string $mode = 'air';

    public string $stage = 'initial';

    public string $search = '';

    public string $issNo = '';

    public string $aanNo = '';

    public string $notice = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(string $mode = 'air'): void
    {
        Gate::authorize('assembly.view');
        $this->mode = in_array($mode, ['air', 'quality', 'stores'], true) ? $mode : 'air';
        $this->stage = ['air' => 'initial', 'quality' => 'initial', 'stores' => 'stores'][$this->mode];
        $this->blank();
    }

    private function blank(): void
    {
        $this->form = ['qty' => '', 'aan_date' => now()->toDateString(), 'assembled_by_code' => '', 'assembled_on' => now()->toDateString(), 'tested_by_code' => '', 'tested_on' => now()->toDateString(),
            'delay_reason_id' => '', 'act_serial_no' => '', 'act_test_pressure' => '', 'act_instrument' => '', 'act_result' => '', 'act_allowed_leak' => '', 'act_time' => '', 'spec_ack' => false,
            'acc' => '', 'ret' => '0', 'date' => now()->toDateString(), 'checks' => [], 'remarks' => '', 'traceability' => '', 'cert_pack' => ''];
    }

    public function updatedStage(): void
    {
        $this->cancel();
    }

    public function cancel(): void
    {
        $this->reset('issNo', 'aanNo');
        $this->resetErrorBag();
        $this->blank();
    }

    private function sparesOnly(): bool
    {
        return ! Gate::allows('assembly.air') && Gate::allows('assembly.air.spares');
    }

    /** Assembly: choose an order to raise an AIR on. */
    public function pickOrder(string $issNo): void
    {
        $this->cancel();
        $this->issNo = $issNo;
    }

    /** Choose an AAN to change (Assembly), inspect (Quality) or receive (Stores). */
    public function pickAan(string $aanNo, AanService $aans): void
    {
        $this->cancel();
        $a = DB::table('asm_aans')->where('aan_no', $aanNo)->where('unit', app(UnitContext::class)->id())->first();
        if ($a === null) {
            return;
        }
        $this->aanNo = $aanNo;
        $num = fn ($v) => $v === null ? '' : (string) (float) $v;
        foreach (['assembled_by_code', 'tested_by_code', 'act_serial_no', 'act_instrument', 'act_result', 'act_allowed_leak', 'act_time', 'traceability'] as $f) {
            $this->form[$f] = (string) $a->{$f};
        }
        $this->form['remarks'] = (string) $a->qa_remarks;
        $this->form['qty'] = $num($a->qty_recd);
        $this->form['delay_reason_id'] = (string) $a->delay_reason_id;
        $this->form['act_test_pressure'] = $num($a->act_test_pressure);
        foreach (['assembled_on', 'tested_on'] as $f) {
            $this->form[$f] = (string) ($a->{$f} ?? now()->toDateString());
        }
        if ($this->mode === 'quality') {
            $initial = $this->stage === 'initial' || ($this->stage === 'all' && $a->final_on === null && $a->init_on === null);
            $this->form['acc'] = $initial ? $num($a->init_acc_qty ?? $a->qty_recd) : $num($a->qty_acc ?? $a->init_acc_qty);
            $this->form['ret'] = $initial ? $num($a->init_ret_qty ?? 0) : $num($a->qty_ret ?? 0);
            $this->form['date'] = (string) (($initial ? $a->init_on : $a->final_on) ?? now()->toDateString());
            $this->form['checks'] = json_decode((string) (($initial ? $a->init_checks : $a->final_checks) ?? '[]'), true) ?: [];
        }
        if ($this->mode === 'stores') {
            $this->form['qty'] = $num($a->qty_acc);
        }
    }

    private function done(string $message): void
    {
        $this->notice = $message;
        $this->cancel();
    }

    public function saveAir(AanService $aans): void
    {
        $this->resetErrorBag();
        abort_unless(Gate::any(['assembly.air', 'assembly.air.spares']), 403);
        if ($this->aanNo !== '') {
            $aans->updateAir($this->aanNo, $this->form, auth()->user());
            $this->done("{$this->aanNo} changed.");

            return;
        }
        $aan = $aans->raiseAir(app(UnitContext::class)->id(), $this->issNo, $this->form, auth()->user(), $this->sparesOnly());
        $this->done("Assembly inspection request is raised for {$aan->aan_no}.");
    }

    public function saveInspection(AanService $aans): void
    {
        Gate::authorize('assembly.aan.quality');
        $this->resetErrorBag();
        $a = DB::table('asm_aans')->where('aan_no', $this->aanNo)->first();
        if ($a !== null && $a->init_on === null) {
            $aans->initial($this->aanNo, $this->form, auth()->user());
            $this->done("Initial inspection saved for {$this->aanNo}.");

            return;
        }
        $aans->final($this->aanNo, $this->form, auth()->user());
        $this->done("Assembly acceptance note saved for {$this->aanNo}.");
    }

    public function certify(AanService $aans): void
    {
        Gate::authorize('assembly.aan.quality');
        $aans->certify($this->aanNo, auth()->user());
        $this->done("Certification pack marked for {$this->aanNo}.");
    }

    public function receive(AanService $aans): void
    {
        Gate::authorize('assembly.aan.stores');
        $this->resetErrorBag();
        $aans->receive($this->aanNo, $this->form, auth()->user());
        $this->done("{$this->aanNo} received into stores.");
    }

    public function render(AanService $aans): View
    {
        $unit = app(UnitContext::class)->id();
        $term = trim($this->search);
        $selected = $this->aanNo !== '' ? DB::table('asm_aans')->where('aan_no', $this->aanNo)->first() : null;
        $order = $this->issNo !== '' ? DB::table('str_issue_orders')->where('iss_no', $this->issNo)->first() : ($selected ? DB::table('str_issue_orders')->where('iss_no', $selected->iss_no)->first() : null);

        return view('assembly::livewire.aans', [
            'orders' => $this->mode === 'air' ? $aans->airOrders($unit, $this->sparesOnly(), $term) : collect(),
            'rows' => $aans->list($unit, $this->stage, $term),
            'selected' => $selected,
            'order' => $order,
            'pending' => $order && $this->issNo !== '' ? $aans->pending($order) : null,
            'tpiCleared' => $selected ? $aans->tpiCleared($selected->serial_no) : true,
            'reasons' => DB::table('lookup_values')->where('list', 'aan_delay_reason')->orderBy('legacy_id')->pluck('name', 'legacy_id'),
            'checks' => config('fcc_assembly.checks'),
            'stages' => $this->mode === 'quality' ? ['initial' => 'Initial inspection', 'final' => 'Final inspection', 'cert' => 'Certification pack', 'all' => 'All'] : ($this->mode === 'stores' ? ['stores' => 'To receive', 'all' => 'All'] : ['initial' => 'Awaiting Quality', 'all' => 'All']),
        ]);
    }
}

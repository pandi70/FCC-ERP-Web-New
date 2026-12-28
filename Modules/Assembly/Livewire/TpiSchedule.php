<?php

namespace Modules\Assembly\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Assembly\Services\TpiService;

/** TPI schedule (desktop TPISchedule): TPI applicable per work order, stage dates and status per serial. */
class TpiSchedule extends Component
{
    public string $search = '';

    public string $wo = '';

    public bool $applicable = true;

    public string $agency = '';

    public string $remarks = '';

    public string $serial = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('assembly.view');
    }

    public function open(string $wo): void
    {
        $this->resetErrorBag();
        $this->reset('serial', 'form');
        $wo = trim($wo);
        if (! DB::table('mrp_serials')->where('unit', app(UnitContext::class)->id())->where('wo_no', $wo)->exists()) {
            $this->addError('wo', 'Invalid work order number.');

            return;
        }
        $this->wo = $wo;
        $o = DB::table('asm_tpi_orders')->where('wo_no', $wo)->first();
        $this->applicable = $o === null ? true : (bool) $o->applicable;
        $this->agency = (string) ($o->agency ?? '');
        $this->remarks = (string) ($o->remarks ?? '');
    }

    public function saveOrder(TpiService $tpi): void
    {
        Gate::authorize('assembly.tpi');
        $tpi->saveOrder(app(UnitContext::class)->id(), $this->wo, $this->applicable, $this->agency, $this->remarks, auth()->user());
        $this->notice = "TPI details saved for {$this->wo}.";
    }

    public function pick(string $serial): void
    {
        $this->resetErrorBag();
        $this->serial = $serial;
        $t = DB::table('asm_tpi_serials')->where('serial_no', $serial)->first();
        $stages = json_decode((string) ($t->stages ?? '[]'), true) ?: [];
        $this->form = ['status' => $t->status ?? 'Scheduled', 'sales_confirmed' => (bool) ($t->sales_confirmed ?? false), 'fail_reason' => (string) ($t->fail_reason ?? ''), 'remarks' => (string) ($t->remarks ?? ''), 'stages' => []];
        foreach (array_keys(config('fcc_assembly.tpi_stages')) as $k) {
            $this->form['stages'][$k] = ['planned' => (string) ($stages[$k]['planned'] ?? ''), 'done' => (string) ($stages[$k]['done'] ?? '')];
        }
    }

    public function saveSerial(TpiService $tpi): void
    {
        Gate::authorize('assembly.tpi');
        $this->resetErrorBag();
        $tpi->saveSerial(app(UnitContext::class)->id(), $this->wo, $this->serial, $this->form, auth()->user());
        $this->notice = "TPI schedule saved for {$this->serial}.";
        $this->reset('serial', 'form');
    }

    public function render(TpiService $tpi): View
    {
        $unit = app(UnitContext::class)->id();

        return view('assembly::livewire.tpi-schedule', [
            'orders' => $tpi->orders($unit, trim($this->search)),
            'serials' => $this->wo !== '' ? $tpi->serials($unit, $this->wo) : collect(),
            'stageNames' => config('fcc_assembly.tpi_stages'),
            'statuses' => config('fcc_assembly.tpi_statuses'),
        ]);
    }
}

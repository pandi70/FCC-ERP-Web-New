<?php

namespace Modules\Assembly\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Assembly\Services\FloorService;

/** Packing box ready (desktop Plan menu, Packingboxready): New / Modify / View per valve serial. */
class PackingBoxReady extends Component
{
    public string $wo = '';

    public string $mode = 'new';

    public string $serial = '';

    public bool $ready = true;

    public string $readyBy = '';

    public string $readyOn = '';

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('assembly.view');
    }

    public function openWo(string $wo): void
    {
        $this->resetErrorBag();
        $this->serial = '';
        $wo = trim($wo);
        if (! DB::table('mrp_serials')->where('unit', app(UnitContext::class)->id())->where('wo_no', $wo)->exists()) {
            $this->addError('wo', 'Invalid work order number.');

            return;
        }
        $this->wo = $wo;
    }

    public function updatedMode(): void
    {
        $this->serial = '';
    }

    public function pick(string $serial): void
    {
        $this->resetErrorBag();
        $b = DB::table('asm_packing_box_ready')->where('serial_no', $serial)->first();
        $this->serial = $serial;
        $this->ready = true;
        $this->readyBy = (string) ($b->ready_by ?? '');
        $this->readyOn = (string) ($b->ready_on ?? now()->toDateString());
    }

    public function save(FloorService $floor): void
    {
        Gate::authorize('assembly.packing-box');
        abort_if($this->mode === 'view', 403);
        $this->resetErrorBag();
        $floor->saveBox(app(UnitContext::class)->id(), $this->serial, $this->ready, $this->readyBy, $this->readyOn, auth()->user(), $this->mode === 'new');
        $this->notice = $this->ready ? "Packing box ready saved for {$this->serial}." : "Packing box ready taken off {$this->serial}.";
        $this->serial = '';
    }

    public function render(FloorService $floor): View
    {
        return view('assembly::livewire.packing-box-ready', [
            'serials' => $this->wo !== '' ? $floor->boxSerials(app(UnitContext::class)->id(), $this->wo, $this->mode) : collect(),
            'employees' => $this->serial !== '' ? $floor->employees() : collect(),
        ]);
    }
}

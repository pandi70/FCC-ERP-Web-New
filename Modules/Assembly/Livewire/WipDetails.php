<?php

namespace Modules\Assembly\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Assembly\Services\FloorService;

/** Assembly WIP details (desktop Assembly_WIP_Details): receipt, technician, actuator and valve painting, valve primer per valve serial. */
class WipDetails extends Component
{
    public string $wo = '';

    /** new | modify | view, as the desktop toolbar */
    public string $mode = 'new';

    public string $serial = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('assembly.view');
    }

    public function openWo(string $wo): void
    {
        $this->resetErrorBag();
        $this->reset('serial', 'form');
        $wo = trim($wo);
        if (! DB::table('mrp_serials')->where('unit', app(UnitContext::class)->id())->where('wo_no', $wo)->exists()) {
            $this->addError('wo', 'Invalid work order number.');

            return;
        }
        $this->wo = $wo;
    }

    public function updatedMode(): void
    {
        $this->reset('serial', 'form');
    }

    public function pick(string $serial): void
    {
        $this->resetErrorBag();
        $w = DB::table('asm_wip_details')->where('unit', app(UnitContext::class)->id())->where('serial_no', $serial)->first();
        $today = now()->toDateString();
        $this->serial = $serial;
        $this->form = [
            'receipt' => (bool) ($w->receipt ?? false), 'receipt_on' => (string) ($w->receipt_on ?? $today),
            'technician_by' => (string) ($w->technician_by ?? ''), 'technician_on' => (string) ($w->technician_on ?? $today),
            'act_paint_na' => (bool) ($w->act_paint_na ?? false), 'act_paint_by' => (string) ($w->act_paint_by ?? ''), 'act_paint_on' => (string) ($w->act_paint_on ?? $today),
            'valve_paint_na' => (bool) ($w->valve_paint_na ?? false), 'valve_paint_by' => (string) ($w->valve_paint_by ?? ''), 'valve_paint_on' => (string) ($w->valve_paint_on ?? $today),
            'valve_primer_id' => (string) ($w->valve_primer_id ?? ''), 'valve_primer_on' => (string) ($w->valve_primer_on ?? $today),
            'remarks' => (string) ($w->remarks ?? ''),
        ];
    }

    public function save(FloorService $floor): void
    {
        Gate::authorize('assembly.wip');
        abort_if($this->mode === 'view', 403);
        $this->resetErrorBag();
        $floor->saveWip(app(UnitContext::class)->id(), $this->serial, $this->form, auth()->user(), $this->mode === 'new');
        $this->notice = "WIP details saved for {$this->serial}.";
        $this->reset('serial', 'form');
    }

    public function render(FloorService $floor): View
    {
        $unit = app(UnitContext::class)->id();

        return view('assembly::livewire.wip-details', [
            'serials' => $this->wo !== '' ? $floor->wipSerials($unit, $this->wo, $this->mode) : collect(),
            'employees' => $this->serial !== '' ? $floor->employees() : collect(),
            'primers' => DB::table('lookup_values')->where('list', 'valve_primer')->orderBy('legacy_id')->pluck('name', 'legacy_id'),
            'completed' => $this->serial !== '' ? $floor->completedOn($this->serial) : null,
            'boxReady' => $this->serial !== '' ? DB::table('asm_packing_box_ready')->where('serial_no', $this->serial)->value('ready_on') : null,
            'old' => $this->serial !== '' ? json_decode((string) DB::table('asm_wip_details')->where('serial_no', $this->serial)->value('old_stages'), true) : null,
        ]);
    }
}

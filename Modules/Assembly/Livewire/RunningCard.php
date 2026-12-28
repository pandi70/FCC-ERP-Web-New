<?php

namespace Modules\Assembly\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Assembly\Services\FloorService;

/** Assembly running card (C# Production "Assembly Running Card"): one card per valve serial, tabs as config running_card.php. */
class RunningCard extends Component
{
    public string $search = '';

    public string $wo = '';

    /** New card picker: work orders with serials still without a card. */
    public bool $adding = false;

    public string $serial = '';

    public string $tab = 'valve';

    /** @var array<string, mixed> */
    public array $data = [];

    public string $notice = '';

    /** Text typed in a part number cell: the picker also lists part master matches for it. */
    public string $partTerm = '';

    public function mount(): void
    {
        Gate::authorize('assembly.view');
    }

    public function newCard(): void
    {
        Gate::authorize('assembly.running-card');
        $this->resetErrorBag();
        $this->reset('serial', 'data', 'wo', 'search');
        $this->adding = true;
    }

    public function closeList(): void
    {
        $this->reset('wo', 'adding', 'serial', 'data');
    }

    public function openWo(string $wo): void
    {
        $this->resetErrorBag();
        $this->reset('serial', 'data');
        $wo = trim($wo);
        if (! DB::table('mrp_serials')->where('unit', app(UnitContext::class)->id())->where('wo_no', $wo)->exists()) {
            $this->addError('wo', 'Invalid work order number.');

            return;
        }
        $this->wo = $wo;
    }

    public function pick(string $serial, FloorService $floor): void
    {
        $this->resetErrorBag();
        $card = DB::table('asm_running_cards')->where('unit', app(UnitContext::class)->id())->where('serial_no', $serial)->first();
        if ($card !== null) {
            $this->wo = $card->wo_no;
        }
        $this->serial = $serial;
        $this->tab = 'valve';
        $this->data = $floor->cardData($card);
    }

    /** A part number typed or picked: search the master for it and fill the material code (desktop part picker). */
    public function updatedData(mixed $value, string $key): void
    {
        if (! preg_match('/^(\w+)\.(g\.\w+\.\w+|x\.\d+)\.part$/', $key, $m)) {
            return;
        }
        $this->partTerm = trim((string) $value);
        $mat = app(FloorService::class)->matCode((string) $value);
        if ($mat !== null) {
            data_set($this->data, "{$m[1]}.{$m[2]}.mat", $mat);
        }
    }

    public function addRow(string $tab): void
    {
        $def = config("fcc_assembly_card.{$tab}.x");
        if ($def === null || count($this->data[$tab]['x'] ?? []) >= $def['max']) {
            return;
        }
        $this->data[$tab]['x'][] = array_fill_keys(array_keys($def['cols']), '');
    }

    public function removeRow(string $tab, int $i): void
    {
        unset($this->data[$tab]['x'][$i]);
        $this->data[$tab]['x'] = array_values($this->data[$tab]['x'] ?? []);
    }

    public function save(FloorService $floor): void
    {
        Gate::authorize('assembly.running-card');
        $this->resetErrorBag();
        $card = $floor->saveCard(app(UnitContext::class)->id(), $this->serial, $this->data, auth()->user());
        $this->notice = "Running card {$card->card_no} saved for {$this->serial}.";
        $this->data = $floor->cardData($card);
    }

    public function render(FloorService $floor): View
    {
        $unit = app(UnitContext::class)->id();
        $card = $this->serial !== '' ? DB::table('asm_running_cards')->where('serial_no', $this->serial)->first() : null;

        return view('assembly::livewire.running-card', [
            'cards' => $this->wo === '' && ! $this->adding ? $floor->cards($unit, trim($this->search)) : collect(),
            'pendingWos' => $this->wo === '' && $this->adding ? $floor->pendingWorkOrders($unit, trim($this->search)) : collect(),
            'newSerials' => $this->wo !== '' ? $floor->cardSerials($unit, $this->wo, false) : collect(),
            'cardSerials' => $this->wo !== '' ? $floor->cardSerials($unit, $this->wo, true) : collect(),
            'card' => $card,
            'valve' => $this->serial !== '' ? $floor->valveDetails($this->serial) : [],
            'tabs' => config('fcc_assembly_card'),
            'employees' => $this->serial !== '' ? $floor->employees() : collect(),
            'parts' => $this->serial !== '' ? $floor->partChoices($this->serial, $this->partTerm) : collect(),
        ]);
    }
}

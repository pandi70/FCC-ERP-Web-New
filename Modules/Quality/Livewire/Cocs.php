<?php

namespace Modules\Quality\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Quality\Services\CocService;

/** Certificate of Conformity (desktop COC). */
class Cocs extends Component
{
    public string $search = '';

    public string $serial = '';

    public string $bomKind = 'general';

    public string $partFilter = '';

    /** @var list<array<string, mixed>> */
    public array $bom = [];

    /** @var array<int|string, bool> */
    public array $picked = [];

    /** @var list<array<string, mixed>> */
    public array $cart = [];

    /** @var array<string, string> */
    public array $head = ['wo_no' => '', 'coc_type' => '1', 'customer' => '', 'project' => '', 'customer_po' => ''];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('quality.view');
    }

    public function find(CocService $cocs): void
    {
        Gate::authorize('quality.coc');
        $this->resetErrorBag();
        $this->validate(['serial' => 'required|string|max:40'], ['serial.required' => 'Serial number should not be empty.']);
        $serial = trim($this->serial);
        $header = $cocs->header($serial);
        if ($header === null) {
            $this->addError('serial', 'This serial number is not known.');

            return;
        }
        if ($this->head['wo_no'] !== '' && $this->head['wo_no'] !== $header['wo_no']) {
            $this->addError('serial', "A certificate covers one work order. These parts are for {$this->head['wo_no']}.");

            return;
        }
        if ($this->head['wo_no'] === '') {
            $this->head = array_merge($this->head, $header);
        }
        $this->bom = $cocs->bomLines($serial, $this->bomKind === 'detailed', trim($this->partFilter))->all();
        $this->picked = [];
        if ($this->bom === []) {
            $this->addError('serial', 'No BOM lines were found for this serial.');
        }
    }

    public function add(): void
    {
        Gate::authorize('quality.coc');
        foreach ($this->bom as $i => $l) {
            if ($this->picked[$i] ?? false) {
                $this->cart[] = ['serial_no' => trim($this->serial), 'part_number' => $l['part_number'], 'description' => $l['description'], 'qty' => $l['qty'], 'heat_no' => 'NA'];
            }
        }
        $this->picked = [];
    }

    public function remove(int $i): void
    {
        unset($this->cart[$i]);
        $this->cart = array_values($this->cart);
        if ($this->cart === [] && $this->bom === []) {
            $this->head['wo_no'] = '';
        }
    }

    public function save(CocService $cocs): void
    {
        Gate::authorize('quality.coc');
        $this->resetErrorBag();
        $no = $cocs->save(app(UnitContext::class)->id(), $this->head, $this->cart, auth()->user()->empcode ?: auth()->user()->username);
        $this->reset('serial', 'partFilter', 'bom', 'picked', 'cart', 'head');
        $this->notice = "COC/{$no} saved.";
    }

    public function render(): View
    {
        $term = trim($this->search);

        return view('quality::livewire.cocs', [
            'list' => DB::table('qc_cocs')->where('unit', app(UnitContext::class)->id())->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('coc_no', 'like', "%{$term}%")->orWhere('serial_no', 'like', "%{$term}%")->orWhere('wo_no', 'like', "%{$term}%")))->orderByDesc('id')->limit(100)->get(),
            'types' => CocService::TYPES,
        ]);
    }
}

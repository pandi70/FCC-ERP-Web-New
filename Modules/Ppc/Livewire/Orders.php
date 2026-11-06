<?php

namespace Modules\Ppc\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Ppc\Services\AssemblyOrderService;

/** Production Orders (desktop AssemblyOrder): pick the serials of a work order, then the steps, and raise one order per serial. */
class Orders extends Component
{
    use WithPagination;

    public string $type = '';

    public string $woTerm = '';

    public string $wo = '';

    /** @var list<array<string, mixed>> */
    public array $serials = [];

    /** @var array<int|string, bool> */
    public array $picked = [];

    public string $sizeFilter = '';

    public string $stdCol = '';

    public string $band = '';

    /** @var list<array<string, mixed>> steps of the order */
    public array $lines = [];

    public string $activityTerm = '';

    /** @var list<array<string, mixed>> */
    public array $extra = [];

    /** @var array<int|string, bool> */
    public array $extraPicked = [];

    public string $notes = '';

    public string $notice = '';

    public string $fType = '';

    public string $fStatus = '';

    public string $fTerm = '';

    public function mount(): void
    {
        Gate::authorize('ppc.view');
    }

    private function unit(): int
    {
        return app(UnitContext::class)->id();
    }

    public function updatedType(): void
    {
        $this->reset('wo', 'woTerm', 'serials', 'picked', 'stdCol', 'band', 'lines', 'extra', 'extraPicked', 'sizeFilter');
    }

    public function updatedFType(): void
    {
        $this->resetPage();
    }

    public function updatedFStatus(): void
    {
        $this->resetPage();
    }

    public function updatedFTerm(): void
    {
        $this->resetPage();
    }

    public function chooseWo(string $wo, AssemblyOrderService $orders): void
    {
        Gate::authorize('ppc.order');
        $this->wo = $wo;
        $this->serials = $orders->serials($this->unit(), $this->type, $wo);
        $this->reset('picked', 'band', 'lines', 'sizeFilter');
    }

    /** @return list<string> */
    private function chosen(): array
    {
        return array_values(array_map(fn ($i) => $this->serials[$i]['serial_no'], array_keys(array_filter($this->picked))));
    }

    /** Desktop Freeze: check the serials, then load the level 1 steps. */
    public function freeze(AssemblyOrderService $orders): void
    {
        Gate::authorize('ppc.order');
        $this->resetErrorBag();
        $this->band = $orders->check($this->type, $this->chosen(), $this->stdCol);
        $this->lines = $orders->activities($this->type, $this->band, true);
    }

    public function unfreeze(): void
    {
        $this->reset('band', 'lines', 'extra', 'extraPicked', 'activityTerm');
    }

    public function findActivities(AssemblyOrderService $orders): void
    {
        $have = array_column($this->lines, 'code');
        $this->extra = array_values(array_filter($orders->activities($this->type, $this->band, false, trim($this->activityTerm)), fn ($a) => ! in_array($a['code'], $have, true)));
        $this->extraPicked = [];
    }

    public function addActivities(): void
    {
        foreach ($this->extra as $i => $a) {
            if ($this->extraPicked[$i] ?? false) {
                $this->lines[] = $a;
            }
        }
        $this->reset('extra', 'extraPicked', 'activityTerm');
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    public function moveLine(int $i, int $by): void
    {
        $to = $i + $by;
        if (isset($this->lines[$i], $this->lines[$to])) {
            [$this->lines[$i], $this->lines[$to]] = [$this->lines[$to], $this->lines[$i]];
        }
    }

    public function save(AssemblyOrderService $orders): void
    {
        Gate::authorize('ppc.order');
        $this->resetErrorBag();
        $numbers = $orders->raise($this->unit(), $this->type, $this->wo, $this->chosen(), $this->lines, $this->notes, $this->stdCol, auth()->user()->empcode ?: auth()->user()->username);
        $this->reset('wo', 'woTerm', 'serials', 'picked', 'stdCol', 'band', 'lines', 'extra', 'extraPicked', 'notes', 'sizeFilter');
        $this->notice = count($numbers) === 1 ? "{$numbers[0]} raised." : count($numbers).' orders raised: '.$numbers[0].' to '.end($numbers).'.';
    }

    public function render(AssemblyOrderService $orders): View
    {
        $term = trim($this->fTerm);
        $sizes = collect($this->serials)->pluck('size')->filter()->unique()->sort(SORT_NUMERIC)->values()->all();
        $stdOptions = match (true) {
            in_array($this->type, ['1', '2'], true) => config('fcc_ppc.std_columns.actuator'),
            $this->type === '3' => config('fcc_ppc.std_columns.accessory'),
            default => [],
        };

        return view('ppc::livewire.orders', [
            'types' => DB::table('ppc_ao_types')->orderBy('code')->pluck('description', 'code')->map(fn ($t) => trim($t))->all(),
            'statuses' => DB::table('ppc_ao_statuses')->orderBy('code')->pluck('description', 'code')->map(fn ($t) => trim($t))->all(),
            'workOrders' => $this->type !== '' && $this->wo === '' ? $orders->workOrders($this->unit(), $this->type, trim($this->woTerm)) : [],
            'sizes' => $sizes, 'stdOptions' => $stdOptions, 'total' => round(array_sum(array_map(fn ($l) => (float) ($l['lead_days'] ?: 0), $this->lines)), 2),
            'list' => DB::table('ppc_assembly_orders')->where('unit', $this->unit())->when($this->fType !== '', fn ($q) => $q->where('ao_type', $this->fType))->when($this->fStatus !== '', fn ($q) => $q->where('status', $this->fStatus))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('ao_no', 'like', "%{$term}%")->orWhere('wo_no', 'like', "%{$term}%")->orWhere('serial_no', 'like', "%{$term}%")))->orderByDesc('ao_no')->paginate(25),
        ]);
    }
}

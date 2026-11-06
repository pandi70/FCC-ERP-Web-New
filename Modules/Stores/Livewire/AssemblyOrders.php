<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Stores\Services\IssueService;

/** Assembly Order (desktop Issue Requisition Slip): pick a ready BOM, set the quantity and due date, remove any line not wanted. */
class AssemblyOrders extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public bool $onlyCovered = false;

    public string $bomNo = '';

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<string> parts taken off this order */
    public array $removed = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('stores.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'onlyCovered'], true)) {
            $this->resetPage();
        }
    }

    private function ready(): ?object
    {
        return $this->bomNo === '' ? null : app(IssueService::class)->availableBoms(app(UnitContext::class)->id())->where('s.bom_no', $this->bomNo)->first();
    }

    public function open(string $bomNo): void
    {
        $this->bomNo = $bomNo;
        $this->removed = [];
        $this->form = ['qty' => (float) ($this->ready()?->balance ?? 0), 'due_date' => now()->toDateString(), 'remarks' => ''];
        $this->resetErrorBag();
    }

    public function removePart(string $part): void
    {
        $this->removed[] = $part;
    }

    public function restoreParts(): void
    {
        $this->removed = [];
    }

    public function save(IssueService $service): void
    {
        Gate::authorize('stores.assembly-order');
        $this->validate(['form.qty' => ['required', 'numeric', 'gt:0'], 'form.due_date' => ['required', 'date'], 'form.remarks' => ['nullable', 'string', 'max:300']], [], ['form.qty' => 'quantity', 'form.due_date' => 'due date']);
        $order = $service->raiseOrder(app(UnitContext::class)->id(), $this->bomNo, $this->form + ['removed' => $this->removed], auth()->user());
        $this->notice = "Assembly order number is {$order->iss_no}.";
        [$this->bomNo, $this->removed] = ['', []];
    }

    public function render(): View
    {
        $service = app(IssueService::class);
        $ready = $this->ready();
        $parts = $ready ? array_diff_key($service->orderParts($this->bomNo, (float) ($this->form['qty'] ?? 0) ?: 1.0), array_flip($this->removed)) : [];
        $unit = app(UnitContext::class)->id();
        $info = DB::table('bom_part_numbers as p')->leftJoin('str_stock as s', fn ($j) => $j->on('s.part_number', '=', 'p.part_number')->where('s.unit', $unit))->whereIn('p.part_number', array_keys($parts))
            ->get(['p.part_number', 'p.description', 'p.uom', 's.on_hand'])->keyBy('part_number');

        return view('stores::livewire.assembly-orders', ['rows' => $service->availableBoms($unit, $this->search, $this->onlyCovered)->paginate(15), 'ready' => $ready, 'parts' => $parts, 'info' => $info]);
    }
}

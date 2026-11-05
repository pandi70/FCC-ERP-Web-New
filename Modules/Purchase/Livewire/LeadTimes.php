<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** MOQ | EOQ | ROL (desktop MOQ: LeadTime per part number). */
class LeadTimes extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('purchase.suppliers.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        Gate::authorize('purchase.suppliers.manage');
        $this->editingId = 0;
        $this->form = ['part_number' => '', 'lead_days' => '', 'user_lead_days' => '', 'calc_lead_days' => '', 'eoq' => ''];
        $this->resetErrorBag();
    }

    public function edit(int $id): void
    {
        Gate::authorize('purchase.suppliers.manage');
        $row = DB::table('pur_lead_times')->find($id);
        $this->editingId = $id;
        $this->form = collect((array) $row)->only(['part_number', 'lead_days', 'user_lead_days', 'calc_lead_days', 'eoq'])->map(fn ($v) => (string) ($v ?? ''))->all();
        $this->resetErrorBag();
    }

    public function save(): void
    {
        Gate::authorize('purchase.suppliers.manage');
        $days = ['nullable', 'integer', 'min:0', 'max:32000'];
        $this->validate([
            'form.part_number' => ['required', 'string', 'max:60', 'exists:bom_part_numbers,part_number',
                Rule::unique('pur_lead_times', 'part_number')->ignore($this->editingId ?: null)],
            'form.lead_days' => $days, 'form.user_lead_days' => $days, 'form.calc_lead_days' => $days, 'form.eoq' => ['nullable', 'integer', 'min:0'],
        ], ['form.part_number.exists' => 'Not in the part number master.'], ['form.part_number' => 'part number', 'form.eoq' => 'economic order quantity']);

        $values = array_map(fn ($v) => $v === '' ? null : $v, $this->form) + ['updated_by_code' => auth()->user()->empcode ?: auth()->user()->username, 'updated_at' => now()];
        if ($this->editingId) {
            DB::table('pur_lead_times')->where('id', $this->editingId)->update($values);
        } else {
            DB::table('pur_lead_times')->insert($values + ['created_at' => now()]);
        }
        $this->notice = "Lead time of {$this->form['part_number']} saved.";
        $this->editingId = null;
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = DB::table('pur_lead_times')->leftJoin('bom_part_numbers', 'bom_part_numbers.part_number', '=', 'pur_lead_times.part_number')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('pur_lead_times.part_number', 'like', "%{$term}%")->orWhere('bom_part_numbers.description', 'like', "%{$term}%")))
            ->orderBy('pur_lead_times.part_number')->select('pur_lead_times.*', 'bom_part_numbers.description')->paginate(50);

        return view('purchase::livewire.lead-times', ['rows' => $rows]);
    }
}

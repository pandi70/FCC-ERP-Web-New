<?php

namespace Modules\Quality\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Quality\Services\InspectionService;
use Modules\Stores\Models\Grn;

/** Goods Acceptance Note screen. */
class InspectionForm extends Component
{
    #[Locked]
    public int $grnId;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, array<string, mixed>> keyed by line number */
    public array $lines = [];

    /** @var list<array<string, mixed>> QC status entries */
    public array $entries = [];

    /** @var array<string, mixed> entry being added */
    public array $entry = [];

    public function mount(Grn $grn): void
    {
        Gate::authorize('quality.gan.manage');
        $this->grnId = $grn->id;
        $this->form = ['qa_date' => ($grn->qa_date ?? now())->toDateString(), 'qa_remarks' => (string) $grn->qa_remarks, 'quarantine_remarks' => (string) $grn->quarantine_remarks,
            'qc_delay_reason_id' => (string) $grn->qc_delay_reason_id];
        foreach ($grn->lines as $l) {
            foreach (InspectionService::QTY_FIELDS as $f) {
                $this->lines[$l->line_no][$f] = (float) $l->{$f} ?: '';
            }
        }
        $this->entries = DB::table('qc_status_entries')->where('grn_id', $grn->id)->orderBy('sno')->get()
            ->map(fn ($e) => ['line_no' => $e->line_no, 'option_id' => $e->option_id, 'qty' => (float) $e->qty, 'batch_no' => (string) $e->batch_no, 'issues' => json_decode((string) $e->issues, true) ?: []])->all();
        $this->resetEntry();
    }

    private function resetEntry(): void
    {
        $this->entry = ['line_no' => (string) (array_key_first($this->lines) ?? ''), 'option_id' => '', 'qty' => '', 'batch_no' => '', 'issues' => []];
    }

    public function addEntry(): void
    {
        $this->validate(['entry.line_no' => ['required', 'integer'], 'entry.option_id' => ['required', 'integer'], 'entry.qty' => ['required', 'numeric', 'gt:0'], 'entry.batch_no' => ['nullable', 'string', 'max:40']],
            ['entry.option_id.required' => 'QC status option should not be empty.', 'entry.qty.required' => 'Quantity should not be blank.'], ['entry.qty' => 'quantity']);
        $this->entries[] = $this->entry;
        $this->resetEntry();
    }

    public function removeEntry(int $i): void
    {
        unset($this->entries[$i]);
        $this->entries = array_values($this->entries);
    }

    /** Accept everything still unallocated on a line. */
    public function acceptRest(int $lineNo): void
    {
        $line = Grn::findOrFail($this->grnId)->lines->firstWhere('line_no', $lineNo);
        $others = array_sum(array_map(fn ($f) => $f === 'qty_accepted' ? 0 : (float) ($this->lines[$lineNo][$f] ?? 0), InspectionService::QTY_FIELDS));
        $this->lines[$lineNo]['qty_accepted'] = max(0, (float) $line->qty_received - $others);
    }

    public function save(InspectionService $service)
    {
        Gate::authorize('quality.gan.manage');
        $this->validate(['form.qa_date' => ['required', 'date'], 'form.qa_remarks' => ['nullable', 'string', 'max:500'], 'form.quarantine_remarks' => ['nullable', 'string', 'max:500'],
            'lines.*.*' => ['nullable', 'numeric', 'min:0']], [], ['form.qa_date' => 'QA date', 'lines.*.*' => 'quantity']);
        $grn = $service->save(Grn::with('lines', 'order')->findOrFail($this->grnId), $this->form, $this->lines, $this->entries, auth()->user());
        session()->flash('status', "Goods Acceptance Note saved for {$grn->grn_no}.");

        return $this->redirectRoute('stores.grns.show', $grn);
    }

    public function render(): View
    {
        return view('quality::livewire.inspection-form', [
            'g' => Grn::with('lines')->findOrFail($this->grnId),
            'options' => DB::table('qc_status_options')->where('for_grn', true)->orderBy('name')->pluck('name', 'id')->all(),
            'reasons' => DB::table('qc_delay_reasons')->orderBy('name')->pluck('name', 'id')->all(),
            'issues' => config('fcc_quality.issues'),
            'register' => DB::table('qc_register_entries')->where('grn_no', Grn::whereKey($this->grnId)->value('grn_no'))->orderBy('line_no')->orderBy('sno')->get(),
        ]);
    }
}

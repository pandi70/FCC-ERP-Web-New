<?php

namespace Modules\Quality\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Json;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Purchase\Models\Supplier;
use Modules\Quality\Services\LineRejectionService as Service;
use Modules\Stores\Services\PartSearch;

/** One line rejection from raising to Stores' scrap note: Assembly or Stores, then Purchase, then Quality. */
class LineRejectionForm extends Component
{
    #[Locked]
    public ?int $lrId = null;

    /** @var array<string, mixed> */
    public array $raise = [];

    /** @var array<string, mixed> */
    public array $purchase = [];

    /** @var array<string, mixed> */
    public array $decision = [];

    public string $issueNo = '';

    public string $scrap = '';

    public string $notice = '';

    public function mount(?int $lrId = null): void
    {
        Gate::authorize('quality.view');
        $this->lrId = $lrId;
        $this->raise = ['source' => 'S', 'lr_date' => now()->toDateString(), 'part_number' => '', 'issue_line_id' => '', 'qty' => '', 'batch_no' => '', 'remarks' => ''];
        if ($lrId !== null) {
            $this->loadRow();
        }
    }

    private function row(): object
    {
        return DB::table('str_line_rejections')->where('id', $this->lrId)->where('unit', app(UnitContext::class)->id())->first() ?? abort(404);
    }

    private function loadRow(): void
    {
        $r = $this->row();
        $this->purchase = ['supplier_id' => (string) $r->supplier_id, 'supplier_ref' => (string) $r->supplier_ref, 'purchase_remarks' => (string) $r->purchase_remarks];
        foreach (array_keys(Service::PURCHASE_FIELDS) as $f) {
            $this->purchase[$f] = (float) $r->{$f};
        }
        $this->decision = ['qa_on' => $r->qa_on ?: now()->toDateString(), 'qa_remarks' => (string) $r->qa_remarks];
        foreach ([...array_keys(Service::DECISION_FIELDS), ...array_keys(Service::CAUSE_FIELDS)] as $f) {
            $this->decision[$f] = (float) $r->{$f};
        }
    }

    #[Json]
    public function searchParts(string $term, string $by = 'number'): array
    {
        return app(PartSearch::class)->search($term, $by);
    }

    public function save(Service $service)
    {
        Gate::authorize('quality.lr.raise');
        $this->validate(['raise.lr_date' => ['required', 'date'], 'raise.qty' => ['required', 'numeric'], 'raise.remarks' => ['required', 'string', 'max:300'], 'raise.batch_no' => ['nullable', 'string', 'max:40']], [], ['raise.lr_date' => 'date', 'raise.qty' => 'quantity', 'raise.remarks' => 'remarks']);
        $lr = $service->raise(app(UnitContext::class)->id(), $this->raise, auth()->user());
        session()->flash('status', "Line rejection {$lr->lr_no} raised.");

        return $this->redirectRoute('quality.line-rejections.show', $lr->id);
    }

    public function savePurchase(Service $service): void
    {
        Gate::authorize('quality.lr.purchase');
        $service->purchaseReview($this->row()->id, $this->purchase, auth()->user());
        $this->notice = 'Purchase review saved.';
    }

    public function saveDecision(Service $service): void
    {
        Gate::authorize('quality.lr.decide');
        $this->validate(['decision.qa_on' => ['required', 'date']], [], ['decision.qa_on' => 'quality date']);
        $service->decide($this->row()->id, $this->decision, auth()->user());
        $this->notice = 'Quality decision saved.';
    }

    public function saveScrap(Service $service): void
    {
        Gate::authorize('stores.adjust');
        $service->scrapNote($this->row()->id, (float) $this->scrap, auth()->user());
        $this->scrap = '';
        $this->notice = 'Scrap note saved.';
    }

    public function render(): View
    {
        $unit = app(UnitContext::class)->id();
        $issue = trim($this->issueNo) === '' ? null : DB::table('str_issues')->where('unit', $unit)->where('issue_no', trim($this->issueNo))->first();

        return view('quality::livewire.line-rejection-form', [
            'r' => $this->lrId ? $this->row() : null, 'issue' => $issue, 'purchaseFields' => Service::PURCHASE_FIELDS, 'decisionFields' => Service::DECISION_FIELDS, 'causeFields' => Service::CAUSE_FIELDS,
            'issueLines' => $issue ? DB::table('str_issue_lines')->where('issue_id', $issue->id)->whereRaw('qty - qty_returned - qty_line_rejected > 0')->orderBy('sno')->get() : collect(),
            'suppliers' => $this->lrId ? Supplier::orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all() : [],
            'dcs' => $this->lrId ? DB::table('str_dcs')->where('line_rejection_id', $this->lrId)->orderBy('id')->get(['id', 'dc_no', 'dc_type']) : collect(),
        ]);
    }
}

<?php

namespace Modules\Sales\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Services\LookupService;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Services\ContractReviewService;

/**
 * WorkOrderListCROE (CR Rev 4.4, 2.4):
 *  New    - OA done, CR not started; red when waiting longer than the alert days
 *  View   - draft, completed and approved; drafts red
 *  Modify - draft and released; drafts red, released green
 * Selecting a row shows its document control and revision history.
 */
class ContractReviewList extends Component
{
    use WithPagination;

    #[Url]
    public string $mode = 'new';

    #[Url(as: 'q')]
    public string $search = '';

    public ?int $selectedId = null;

    public string $panel = 'documents';

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('sales.croe.view');
        if (! in_array($this->mode, ['new', 'view', 'modify'], true)) {
            $this->mode = 'new';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'mode'], true)) {
            $this->resetPage();
            $this->selectedId = null;
        }
    }

    public function select(int $workOrderId): void
    {
        $this->selectedId = $workOrderId;
    }

    /** Start the contract review of a work order (buttonEditCR "New"). */
    public function start(int $workOrderId, ContractReviewService $service)
    {
        Gate::authorize('sales.croe.update');
        $wo = WorkOrder::query()->inCurrentUnit()->findOrFail($workOrderId);
        $service->start($wo, auth()->user());

        return $this->redirectRoute('sales.croe.show', $wo);
    }

    /** ButtonclearDraft: remove the draft (never approved) or go back to the last approved issue. */
    public function clearDraft(int $workOrderId, ContractReviewService $service): void
    {
        Gate::authorize('sales.croe.update');
        $cr = WorkOrder::query()->inCurrentUnit()->findOrFail($workOrderId)->contractReview;
        abort_if($cr === null, 404);
        $result = $service->discardDraft($cr, auth()->user());
        $this->notice = $result === null ? 'Draft removed; the work order is back to "CR not started".' : "Draft cleared; back to approved issue {$result->issue_no}.";
    }

    public function render(LookupService $lookups): View
    {
        $query = WorkOrder::query()
            ->inCurrentUnit()
            ->where('status', 'open')
            ->with(['customer:id,code,company_name', 'contractReview'])
            ->search($this->search);

        match ($this->mode) {
            'new' => $query->where(fn ($q) => $q->doesntHave('contractReview')
                ->orWhereHas('contractReview', fn ($c) => $c->where('stage', ContractReview::NEW))),
            'view' => $query->whereHas('contractReview', fn ($c) => $c->where('stage', '!=', ContractReview::NEW)),
            'modify' => $query->whereHas('contractReview', fn ($c) => $c->whereIn('stage', [ContractReview::DRAFT, ContractReview::APPROVED])),
        };

        $selected = $this->selectedId
            ? WorkOrder::query()->inCurrentUnit()->with(['contractReview.documents', 'contractReview.revisions.preparedBy', 'contractReview.revisions.approvedBy'])->find($this->selectedId)
            : null;

        return view('sales::livewire.contract-review-list', [
            'orders' => $query->orderByDesc('id')->paginate(25),
            'selected' => $selected,
            'alertDays' => (int) config('fcc_sales.cr_new_alert_days'),
            'docDescs' => $lookups->options('croe_doc_desc'),
            'originators' => $lookups->options('croe_doc_originator'),
        ]);
    }
}

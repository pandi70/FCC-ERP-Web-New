<?php

namespace Modules\Sales\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Sales\Models\ContractReview;

/**
 * ContractReviewApproval list (CR Rev 4.4, 2.4):
 *  pending  - CR complete, waiting for approval; red when due within 1 day
 *  approved - approved reviews
 */
class ContractReviewApprovals extends Component
{
    use WithPagination;

    #[Url]
    public string $show = 'pending';

    public function mount(): void
    {
        Gate::authorize('sales.croe.approve');
    }

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $reviews = ContractReview::query()
            ->whereHas('workOrder', fn ($q) => $q->inCurrentUnit())
            ->with(['workOrder.customer:id,company_name', 'completedBy:id,name', 'approvedBy:id,name'])
            ->where('stage', $this->show === 'approved' ? ContractReview::APPROVED : ContractReview::COMPLETED)
            ->orderBy($this->show === 'approved' ? 'approved_at' : 'completed_at', $this->show === 'approved' ? 'desc' : 'asc')
            ->paginate(25);

        return view('sales::livewire.contract-review-approvals', ['reviews' => $reviews]);
    }
}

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

/** Work order status across the flow: OA -> CR draft -> CR complete -> approved. */
class WorkOrderList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $stage = 'all';

    public function mount(): void
    {
        Gate::authorize('sales.work-orders.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'stage'], true)) {
            $this->resetPage();
        }
    }

    public function render(LookupService $lookups): View
    {
        $orders = WorkOrder::query()
            ->inCurrentUnit()
            ->where('status', '!=', 'cancelled')
            ->with(['customer:id,code,company_name', 'contractReview:id,work_order_id,stage,issue_no,rework', 'lines:id,work_order_id'])
            ->search($this->search)
            ->when($this->stage === 'no_cr', fn ($q) => $q->where(fn ($q) => $q->doesntHave('contractReview')
                ->orWhereHas('contractReview', fn ($c) => $c->where('stage', ContractReview::NEW))))
            ->when(in_array($this->stage, [ContractReview::DRAFT, ContractReview::COMPLETED, ContractReview::APPROVED], true),
                fn ($q) => $q->whereHas('contractReview', fn ($c) => $c->where('stage', $this->stage)))
            ->orderByDesc('id')
            ->paginate(25);

        return view('sales::livewire.work-order-list', [
            'orders' => $orders,
            'currencies' => $lookups->metaField('currency', 'code'),
        ]);
    }
}

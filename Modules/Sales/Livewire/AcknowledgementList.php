<?php

namespace Modules\Sales\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Services\LookupService;
use Modules\Sales\Models\WorkOrder;

/** WorkOrderAcknowledgementList (CR Rev 4.4, 2.3): search by WO number, customer or LOI. */
class AcknowledgementList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = 'open';

    public function mount(): void
    {
        Gate::authorize('sales.oa.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render(LookupService $lookups): View
    {
        $orders = WorkOrder::query()
            ->inCurrentUnit()
            ->with(['customer:id,code,company_name', 'contractReview:id,work_order_id,stage,issue_no,rework', 'quote:id,quote_no'])
            ->search($this->search)
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->orderByDesc('id')
            ->paginate(25);

        return view('sales::livewire.acknowledgement-list', [
            'orders' => $orders,
            'currencies' => $lookups->metaField('currency', 'code'),
            'woTypes' => $lookups->options('wo_type'),
        ]);
    }
}

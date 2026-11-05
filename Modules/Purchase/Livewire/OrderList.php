<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\PurchaseOrder;

/** Purchase orders (desktop "PO View": all POs, filters by status and type). */
class OrderList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $state = 'open';

    #[Url]
    public string $type = '';

    public function mount(): void
    {
        Gate::authorize('purchase.orders.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'state', 'type'], true)) {
            $this->resetPage();
        }
    }

    public function render(LookupService $lookups): View
    {
        $orders = PurchaseOrder::query()->inCurrentUnit()->with('supplier:id,code,name')->withCount('lines')->search($this->search)
            ->when($this->state === 'open', fn ($q) => $q->where('status', 'open'))
            ->when(in_array($this->state, [PurchaseOrder::REQUESTED, PurchaseOrder::APPROVED, PurchaseOrder::SENT], true),
                fn ($q) => $q->where('status', 'open')->where('approval_status', $this->state))
            ->when($this->state === 'amended', fn ($q) => $q->where('status', 'amended'))
            ->when($this->type !== '', fn ($q) => $q->where('po_type', (int) $this->type))
            ->orderByDesc('po_date')->orderByDesc('id')->paginate(25);

        return view('purchase::livewire.order-list', ['orders' => $orders, 'currencies' => $lookups->metaField('currency', 'code')]);
    }
}

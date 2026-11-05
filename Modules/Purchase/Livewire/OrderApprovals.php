<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Services\PurchaseOrderService;

/**
 * Desktop "Approval Process" (Poapproval): POs requested for approval, and approved POs
 * waiting to be downloaded / sent to the supplier.
 */
class OrderApprovals extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = PurchaseOrder::REQUESTED;

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('purchase.orders.approve');
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function approve(int $id, PurchaseOrderService $service): void
    {
        Gate::authorize('purchase.orders.approve');
        $po = $service->approve($this->find($id), auth()->user());
        $this->notice = "PO {$po->po_no} approved.";
    }

    public function send(int $id, PurchaseOrderService $service): void
    {
        Gate::authorize('purchase.orders.approve');
        $po = $service->send($this->find($id), auth()->user());
        $this->notice = "PO {$po->po_no} marked as sent to the supplier.";
    }

    public function render(LookupService $lookups, PurchaseOrderService $service): View
    {
        $base = fn (string $state) => PurchaseOrder::query()->inCurrentUnit()->where('status', 'open')->where('approval_status', $state);
        $orders = $base($this->tab === PurchaseOrder::APPROVED ? PurchaseOrder::APPROVED : PurchaseOrder::REQUESTED)
            ->with('supplier:id,code,name', 'creator:id,name')->withCount('lines')->orderBy('po_date')->paginate(25);

        return view('purchase::livewire.order-approvals', [
            'orders' => $orders, 'currencies' => $lookups->metaField('currency', 'code'),
            'big' => $orders->getCollection()->mapWithKeys(fn ($po) => [$po->id => $service->valueInInr($po) > config('fcc_purchase.approval_confirm_above')])->all(),
            'counts' => [PurchaseOrder::REQUESTED => $base(PurchaseOrder::REQUESTED)->count(), PurchaseOrder::APPROVED => $base(PurchaseOrder::APPROVED)->count()],
        ]);
    }

    private function find(int $id): PurchaseOrder
    {
        return PurchaseOrder::query()->inCurrentUnit()->findOrFail($id);
    }
}

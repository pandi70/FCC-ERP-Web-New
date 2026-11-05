<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Services\PurchaseOrderService;

/** One purchase order with its approval actions and amendment history (desktop PO view + Poapproval). */
class OrderView extends Component
{
    #[Locked]
    public int $orderId;

    public string $notice = '';

    public function mount(PurchaseOrder $order): void
    {
        Gate::authorize('purchase.orders.view');
        $this->orderId = $order->id;
    }

    public function approve(PurchaseOrderService $service): void
    {
        Gate::authorize('purchase.orders.approve');
        $service->approve($this->order(), auth()->user());
        $this->notice = 'PO approved successfully.';
    }

    public function send(PurchaseOrderService $service): void
    {
        Gate::authorize('purchase.orders.approve');
        $service->send($this->order(), auth()->user());
        $this->notice = 'PO marked as sent to the supplier.';
    }

    public function render(LookupService $lookups, PurchaseOrderService $service): View
    {
        $po = $this->order()->load('supplier.contacts', 'lines', 'creator', 'approver');

        return view('purchase::livewire.order-view', [
            'po' => $po, 'currency' => $lookups->metaField('currency', 'code')[$po->currency_id] ?? '',
            'versions' => PurchaseOrder::where('base_no', $po->base_no)->orderBy('amendment_no')->get(['id', 'po_no', 'po_date', 'status', 'approval_status', 'total_value', 'amend_reason']),
            'bigPo' => $service->valueInInr($po) > config('fcc_purchase.approval_confirm_above'),
            'terms' => array_filter([
                'Price basis' => trim(($lookups->name('price_basis', $po->price_basis_id) ?? '').' '.$po->price_basis_location),
                'Payment terms' => $lookups->name('payment_terms', $po->payment_terms_id),
                'Insurance' => $lookups->name('misc_expense', $po->insurance_id),
                'Freight' => $lookups->name('misc_expense', $po->freight_id),
                'Packing & carriage' => $lookups->name('misc_expense', $po->packing_id),
                'Freight forwarder' => $po->freight_forwarder, 'Mode of transport' => $po->mode_of_transport, 'Place of delivery' => $po->place_of_delivery,
                'Test certificate' => $po->test_certificate, 'Despatch instruction' => $po->despatch_instruction, 'Special instruction' => $po->special_instruction,
            ]),
        ]);
    }

    private function order(): PurchaseOrder
    {
        return PurchaseOrder::findOrFail($this->orderId);
    }
}

<?php

namespace Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\UnitContext;
use Illuminate\View\View;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Models\SupplierPrice;

/** Page wrappers: layout + one Livewire component. Permissions are checked in the routes and the components. */
class PurchasePageController extends Controller
{
    public function suppliers(): View
    {
        return view('purchase::pages.page', ['title' => 'Suppliers', 'component' => 'purchase.supplier-list', 'params' => []]);
    }

    public function supplierForm(?Supplier $supplier = null): View
    {
        $supplier = $supplier?->exists ? $supplier : null; // the /new route has no record
        return view('purchase::pages.page', ['title' => $supplier ? "Supplier {$supplier->code}" : 'New supplier',
            'component' => 'purchase.supplier-form', 'params' => ['supplier' => $supplier]]);
    }

    public function prices(): View
    {
        return view('purchase::pages.page', ['title' => 'Supplier Price & Leadtime', 'component' => 'purchase.price-list', 'params' => []]);
    }

    public function priceForm(?SupplierPrice $price = null): View
    {
        $price = $price?->exists ? $price : null; // the /new route has no record
        return view('purchase::pages.page', ['title' => $price ? 'Modify supplier price' : 'New supplier price', 'component' => 'purchase.price-form', 'params' => ['price' => $price]]);
    }

    public function orders(): View
    {
        return view('purchase::pages.page', ['title' => 'Purchase Orders', 'component' => 'purchase.order-list', 'params' => []]);
    }

    public function order(PurchaseOrder $order): View
    {
        $this->sameUnit($order->unit);

        return view('purchase::pages.page', ['title' => "PO {$order->po_no}", 'component' => 'purchase.order-view', 'params' => ['order' => $order]]);
    }

    public function orderForm(?PurchaseOrder $order = null): View
    {
        $order = $order?->exists ? $order : null; // the /new route has no record
        if ($order) {
            $this->sameUnit($order->unit);
        }

        return view('purchase::pages.page', ['title' => $order ? ($order->editable() ? "Modify PO {$order->po_no}" : "Amend PO {$order->po_no}") : 'New purchase order',
            'component' => 'purchase.order-form', 'params' => ['order' => $order]]);
    }

    public function approvals(): View
    {
        return view('purchase::pages.page', ['title' => 'PO Approval', 'component' => 'purchase.order-approvals', 'params' => []]);
    }

    /** Printable purchase order (browser Print / Save as PDF). */
    public function print(PurchaseOrder $order, LookupService $lookups): View
    {
        $this->sameUnit($order->unit);
        $order->load('supplier.contacts', 'lines', 'approver', 'creator');

        return view('purchase::print.order', [
            'po' => $order, 'currency' => $lookups->metaField('currency', 'code')[$order->currency_id] ?? '',
            'terms' => [
                'Price basis' => trim(($lookups->name('price_basis', $order->price_basis_id) ?? '').' '.$order->price_basis_location),
                'Payment terms' => $lookups->name('payment_terms', $order->payment_terms_id),
                'Insurance' => $lookups->name('misc_expense', $order->insurance_id),
                'Freight' => $lookups->name('misc_expense', $order->freight_id),
                'Packing & carriage' => $lookups->name('misc_expense', $order->packing_id),
                'Freight forwarder' => $order->freight_forwarder, 'Mode of transport' => $order->mode_of_transport,
                'Place of delivery' => $order->place_of_delivery, 'Test certificate' => $order->test_certificate,
                'Despatch instruction' => $order->despatch_instruction, 'Special instruction' => $order->special_instruction,
            ],
        ]);
    }

    private function sameUnit(int $unit): void
    {
        abort_unless($unit === app(UnitContext::class)->id(), 404);
    }
}

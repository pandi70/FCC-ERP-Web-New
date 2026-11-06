<?php

namespace Modules\Purchase\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Purchase\Services\SubcontractService;

/** Sub-contract Order Placement: shop order requests waiting for a PO, and what each open sub-contract PO still has to receive. */
class SubcontractOrders extends Component
{
    use WithPagination;

    public function mount(): void
    {
        Gate::authorize('purchase.orders.view');
    }

    public function render(SubcontractService $service): View
    {
        $unit = app(UnitContext::class)->id();
        $rows = DB::table('pur_orders as o')->join('pur_suppliers as s', 's.id', '=', 'o.supplier_id')->join('pur_order_sub_materials as m', 'm.base_no', '=', 'o.base_no')->where('o.unit', $unit)->where('o.status', 'open')
            ->whereIn('o.po_type', config('fcc_stores.subcontract_po_types'))->orderByDesc('o.po_date')->orderBy('o.po_no')->select('o.id', 'o.po_no', 'o.po_date', 'o.shop_order_no', 's.name as supplier', 'm.output_part', 'm.input_part', 'm.qty', 'm.sent_qty', 'm.returned_qty')->paginate(25);

        return view('purchase::livewire.subcontract-orders', ['requests' => $service->requests($unit), 'rows' => $rows]);
    }
}

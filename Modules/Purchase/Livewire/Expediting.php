<?php

namespace Modules\Purchase\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\PurchaseOrderLine;

/**
 * Expediting of open PO lines (desktop SupplierOA "Supplier Order Acknowledgement",
 * Supplierdeliverydate "Supplier Delivery Date Updation" and Criticalexpedition).
 */
class Expediting extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $show = 'pending';     // pending | overdue | oa_pending | critical

    public ?int $lineId = null;

    public bool $allLines = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('purchase.orders.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'show'], true)) {
            $this->resetPage();
            $this->lineId = null;
        }
    }

    public function edit(int $id): void
    {
        Gate::authorize('purchase.orders.create');
        $line = PurchaseOrderLine::findOrFail($id);
        $this->lineId = $id;
        $this->allLines = false;
        $this->form = ['oa_no' => (string) $line->oa_no, 'oa_date' => (string) $line->oa_date?->format('Y-m-d'), 'supplier_date' => (string) $line->supplier_date?->format('Y-m-d'),
            'supplier_status' => (string) $line->supplier_status, 'delay_reason' => (string) $line->delay_reason, 'lc_dap_ct3' => (string) $line->lc_dap_ct3,
            'excess_remarks' => (string) $line->excess_remarks, 'critical' => (bool) $line->critical];
        $this->resetErrorBag();
    }

    public function save(): void
    {
        Gate::authorize('purchase.orders.create');
        $this->validate([
            'form.oa_no' => ['nullable', 'string', 'max:20'], 'form.oa_date' => ['nullable', 'date', 'before_or_equal:today'],
            'form.supplier_date' => ['nullable', 'date'], 'form.supplier_status' => ['nullable', 'string', 'max:60'], 'form.delay_reason' => ['nullable', 'string', 'max:22'],
            'form.lc_dap_ct3' => ['nullable', 'string', 'max:30'], 'form.excess_remarks' => ['nullable', 'string', 'max:250'], 'form.critical' => ['boolean'],
        ], ['form.oa_date.before_or_equal' => "OA date should not be greater than today's date."], ['form.oa_no' => 'OA number', 'form.supplier_date' => 'supplier delivery date']);

        $line = PurchaseOrderLine::findOrFail($this->lineId);
        $lines = $this->allLines ? PurchaseOrderLine::where('order_id', $line->order_id)->get() : collect([$line]);
        $by = auth()->user()->empcode ?: auth()->user()->username;
        $f = array_map(fn ($v) => $v === '' ? null : $v, $this->form);
        $skipped = [];
        foreach ($lines as $l) {
            $values = ['supplier_status' => $f['supplier_status'], 'delay_reason' => $f['delay_reason'], 'lc_dap_ct3' => $f['lc_dap_ct3'],
                'excess_remarks' => $f['excess_remarks'], 'critical' => (bool) $f['critical']];
            if ($f['oa_no'] !== $l->oa_no || $f['oa_date'] !== $l->oa_date?->format('Y-m-d')) {
                $values += ['oa_no' => $f['oa_no'], 'oa_date' => $f['oa_date'], 'oa_received_on' => $f['oa_no'] ? now()->toDateString() : null, 'oa_entered_by' => $by];
            }
            if ($f['supplier_date'] !== $l->supplier_date?->format('Y-m-d')) {
                if ((float) $l->received_qty > 0) {
                    $skipped[] = "line {$l->line_no}"; // "GRN Raised For this Line Item Cannot Modify"
                } else {
                    $history = $l->supplier_date_history ?? [];
                    if ($l->supplier_date) {
                        $history[] = ['date' => $l->supplier_date->format('Y-m-d'), 'by' => $l->date_entered_by, 'on' => $l->date_entered_on?->format('Y-m-d')];
                    }
                    $values += ['supplier_date' => $f['supplier_date'], 'supplier_date_history' => $history, 'date_entered_by' => $by, 'date_entered_on' => now()->toDateString()];
                }
            }
            $l->forceFill($values)->save();
        }
        $po = PurchaseOrder::find($line->order_id);
        $this->notice = "PO {$po->po_no}: ".($this->allLines ? $lines->count().' line(s)' : "line {$line->line_no}").' updated.'
            .($skipped ? ' Delivery date not changed on '.implode(', ', $skipped).': GRN raised for those line items.' : '');
        $this->lineId = null;
    }

    public function render(): View
    {
        $term = trim($this->search);
        $today = Carbon::today()->toDateString();
        $rows = PurchaseOrderLine::query()
            ->join('pur_orders', 'pur_orders.id', '=', 'pur_order_lines.order_id')
            ->join('pur_suppliers', 'pur_suppliers.id', '=', 'pur_orders.supplier_id')
            ->where('pur_orders.unit', app(UnitContext::class)->id())
            ->where('pur_orders.status', 'open')->whereIn('pur_orders.approval_status', [PurchaseOrder::APPROVED, PurchaseOrder::SENT])
            ->whereColumn('pur_order_lines.received_qty', '<', 'pur_order_lines.qty')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('pur_orders.po_no', 'like', "%{$term}%")->orWhere('pur_order_lines.part_number', 'like', "%{$term}%")
                ->orWhere('pur_suppliers.name', 'like', "%{$term}%")->orWhere('pur_order_lines.oa_no', 'like', "%{$term}%")))
            ->when($this->show === 'overdue', fn ($q) => $q->whereRaw('COALESCE(pur_order_lines.supplier_date, pur_order_lines.due_date) < ?', [$today]))
            ->when($this->show === 'oa_pending', fn ($q) => $q->whereNull('pur_order_lines.oa_no'))
            ->when($this->show === 'critical', fn ($q) => $q->where('pur_order_lines.critical', true))
            ->orderByRaw('COALESCE(pur_order_lines.supplier_date, pur_order_lines.due_date)')
            ->select('pur_order_lines.*', 'pur_orders.po_no', 'pur_orders.po_date', 'pur_suppliers.code as supplier_code', 'pur_suppliers.name as supplier_name')
            ->paginate(50);

        return view('purchase::livewire.expediting', ['rows' => $rows, 'today' => $today]);
    }
}

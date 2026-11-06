<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Stores\Services\GrnService;

/** Raise a Goods Receipt Note against an approved PO (desktop Stores GRNDetails). */
class GrnForm extends Component
{
    #[Url(as: 'po')]
    public string $orderId = '';

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, array<string, mixed>> keyed by PO serial number */
    public array $lines = [];

    public function mount(): void
    {
        Gate::authorize('stores.grn.create');
        $this->form = ['grn_date' => now()->toDateString(), 'invoice_no' => '', 'invoice_date' => '', 'gate_no' => '', 'gate_date' => now()->toDateString(),
            'transporter_id' => '', 'lr_no' => '', 'stores_remarks' => ''];
        $this->loadLines();
    }

    public function updatedOrderId(): void
    {
        $this->loadLines();
    }

    private function loadLines(): void
    {
        $this->lines = [];
        $order = $this->order();
        foreach ($order?->lines ?? [] as $l) {
            if ((float) $l->received_qty < (float) $l->qty) {
                $this->lines[$l->line_no] = ['line_no' => $l->line_no, 'qty' => '', 'batch_no' => '', 'weight' => '', 'hs_code' => ''];
            }
        }
    }

    private function order(): ?PurchaseOrder
    {
        return $this->orderId === '' ? null : PurchaseOrder::with('lines', 'supplier')->inCurrentUnit()->find((int) $this->orderId);
    }

    public function save(GrnService $service)
    {
        Gate::authorize('stores.grn.create');
        $text = fn (int $max, bool $required = false) => [$required ? 'required' : 'nullable', 'string', "max:{$max}"];
        $this->validate([
            'orderId' => ['required', 'integer'], 'form.grn_date' => ['required', 'date'], 'form.invoice_no' => $text(40, true), 'form.invoice_date' => ['required', 'date'],
            'form.gate_no' => $text(20, true), 'form.gate_date' => ['required', 'date'], 'form.transporter_id' => ['nullable', 'integer'], 'form.lr_no' => $text(40),
            'form.stores_remarks' => $text(500), 'lines.*.qty' => ['nullable', 'numeric', 'min:0'], 'lines.*.batch_no' => $text(40), 'lines.*.weight' => ['nullable', 'numeric', 'min:0'], 'lines.*.hs_code' => $text(20),
        ], ['form.invoice_no.required' => 'Kindly enter the Invoice / DC number.', 'form.gate_no.required' => 'Kindly enter the gate serial number.'],
            ['orderId' => 'PO', 'form.invoice_date' => 'invoice date', 'form.gate_date' => 'gate date', 'form.grn_date' => 'GRN date']);
        $grn = $service->receive($this->order() ?? abort(404), $this->form, $this->lines, auth()->user());
        session()->flash('status', "GRN {$grn->grn_no} saved. It now waits for Quality.");

        return $this->redirectRoute('stores.grns.show', $grn);
    }

    public function render(GrnService $service): View
    {
        return view('stores::livewire.grn-form', [
            'order' => $this->order(),
            'orders' => $service->receivableOrders(app(UnitContext::class)->id())->get(['id', 'po_no', 'po_date', 'supplier_id']),
            'transporters' => DB::table('str_transporters')->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }
}

<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Json;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Stores\Services\DcService;
use Modules\Stores\Services\PartSearch;

/** New delivery challan: one form, fields by type (desktop Delivery Challan tabs). */
class DcForm extends Component
{
    #[Url]
    public string $type = 'returnable';

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<array<string, mixed>> */
    public array $lines = [];

    public function mount(): void
    {
        Gate::authorize('stores.dc');
        $this->form = ['dc_date' => now()->toDateString(), 'supplier_id' => '', 'order_id' => '', 'grn_id' => '', 'line_rejection_id' => '', 'debit_note_no' => '', 'debit_note_date' => now()->toDateString(), 'transporter_id' => '', 'lr_no' => '', 'remarks' => '', 'cgst' => '0', 'sgst' => '0', 'igst' => '0'];
        $this->addLine();
    }

    public function updatedType(): void
    {
        $this->lines = [];
        $this->form['order_id'] = $this->form['grn_id'] = $this->form['line_rejection_id'] = '';
        $this->addLine();
    }

    public function addLine(): void
    {
        if (in_array($this->type, ['returnable', 'manual'], true)) {
            $this->lines[] = ['part_number' => '', 'description' => '', 'batch_no' => '', 'qty' => '', 'unit_value' => ''];
        }
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    /** Sub-contract: each PO line and the material the PO sends for it (old POSubDCPartDetails). */
    public function updatedFormOrderId(): void
    {
        $this->lines = [];
        $order = PurchaseOrder::with('lines')->find((int) $this->form['order_id']);
        if ($order === null) {
            return;
        }
        $materials = DB::table('pur_order_sub_materials')->where('base_no', $order->base_no)->get()->groupBy('output_part');
        $shop = $order->shop_order_no ? DB::table('ms_shop_orders')->where('order_no', $order->shop_order_no)->first() : null;
        foreach ($order->lines as $l) {
            if ((float) $l->received_qty >= (float) $l->qty) {
                continue;
            }
            foreach ($materials[$l->part_number] ?? [] as $m) {
                $left = max(0, (float) $m->qty - (float) $m->sent_qty);
                $this->lines[] = ['po_line_no' => $l->line_no, 'output_part' => $l->part_number, 'part_number' => $m->input_part, 'input_per_output' => (float) $m->qty / (float) $l->qty ?: 1, 'batch_no' => '', 'qty' => $left, 'unit_value' => $shop ? $this->shopValue($shop) : (float) $m->unit_value];
            }
        }
        $this->form['supplier_id'] = (string) $order->supplier_id;
    }

    /** Shop goods go out at the value of the raw material in them (desktop socost). */
    private function shopValue(object $shop): float
    {
        return round((float) DB::table('ms_order_materials')->where('order_id', $shop->id)->selectRaw('COALESCE(SUM(qty * unit_value), 0) as v')->value('v') / max(1.0, (float) $shop->qty), 2);
    }

    /** Returnable and non-returnable against a line rejection: what Quality decided and is not sent yet. */
    public function updatedFormLineRejectionId(): void
    {
        $this->lines = [];
        $this->form['grn_id'] = '';
        $lr = DB::table('str_line_rejections')->where('id', (int) $this->form['line_rejection_id'])->where('unit', app(UnitContext::class)->id())->first();
        if ($lr === null) {
            $this->addLine();

            return;
        }
        $free = $this->type === 'returnable' ? (float) $lr->qty_dc_return - (float) $lr->dc_return_entered : (float) $lr->qty_nrdc - (float) $lr->nrdc_entered;
        $this->lines[] = ['part_number' => $lr->part_number, 'free' => $free, 'batch_no' => (string) $lr->batch_no, 'qty' => $free, 'unit_value' => (float) $lr->unit_value];
        if ($lr->supplier_id) {
            $this->form['supplier_id'] = (string) $lr->supplier_id;
        }
    }

    /** Rework and non-returnable: what is free to send from the GRN. */
    public function updatedFormGrnId(): void
    {
        $this->lines = [];
        foreach (DB::table('str_grn_lines')->where('grn_id', (int) $this->form['grn_id'])->orderBy('line_no')->get() as $l) {
            $free = $this->type === 'rework' ? (float) $l->qty_rework - (float) $l->rework_dc_qty : (float) $l->qty_rejected + (float) $l->qty_nrdc - (float) $l->nrdc_dc_qty;
            if ($free > 0) {
                $this->lines[] = ['grn_line_id' => $l->id, 'part_number' => $l->part_number, 'free' => $free, 'batch_no' => (string) $l->batch_no, 'qty' => $free];
            }
        }
        $supplier = DB::table('str_grns')->where('id', (int) $this->form['grn_id'])->value('supplier_id');
        if ($supplier) {
            $this->form['supplier_id'] = (string) $supplier;
        }
    }

    #[Json]
    public function searchParts(string $term, string $by = 'number'): array
    {
        return app(PartSearch::class)->search($term, $by);
    }

    public function save(DcService $service)
    {
        Gate::authorize('stores.dc');
        $this->validate(['form.dc_date' => ['required', 'date'], 'form.supplier_id' => ['required', 'integer'], 'form.remarks' => ['nullable', 'string', 'max:300'], 'form.lr_no' => ['nullable', 'string', 'max:40'], 'form.debit_note_no' => ['nullable', 'string', 'max:40'], 'form.debit_note_date' => ['nullable', 'date'],
            'form.cgst' => ['nullable', 'numeric', 'min:0'], 'form.sgst' => ['nullable', 'numeric', 'min:0'], 'form.igst' => ['nullable', 'numeric', 'min:0'], 'lines.*.qty' => ['nullable', 'numeric', 'min:0']],
            [], ['form.dc_date' => 'DC date', 'form.supplier_id' => 'supplier', 'lines.*.qty' => 'quantity']);
        $dc = $service->raise($this->type, app(UnitContext::class)->id(), $this->form, $this->lines, auth()->user());
        session()->flash('status', "DC {$dc->dc_no} saved.");

        return $this->redirectRoute('stores.dcs.show', $dc->id);
    }

    public function render(): View
    {
        $unit = app(UnitContext::class)->id();

        return view('stores::livewire.dc-form', [
            'types' => DcService::TYPES,
            'suppliers' => Supplier::where('is_inactive', false)->where('status', 'active')->orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all(),
            'orders' => $this->type === 'subcontract' ? PurchaseOrder::query()->where('unit', $unit)->where('status', 'open')->whereIn('po_type', config('fcc_stores.subcontract_po_types'))
                ->when($this->form['supplier_id'] !== '', fn ($q) => $q->where('supplier_id', (int) $this->form['supplier_id']))->orderByDesc('po_date')->pluck('po_no', 'id')->all() : [],
            'grns' => in_array($this->type, ['rework', 'non_returnable'], true) ? DB::table('str_grns as g')->join('str_grn_lines as l', 'l.grn_id', '=', 'g.id')->where('g.unit', $unit)
                ->whereRaw($this->type === 'rework' ? 'l.qty_rework > l.rework_dc_qty' : 'l.qty_rejected + l.qty_nrdc > l.nrdc_dc_qty')->distinct()->orderByDesc('g.id')->pluck('g.grn_no', 'g.id')->all() : [],
            'rejections' => in_array($this->type, ['returnable', 'non_returnable'], true) ? DB::table('str_line_rejections')->where('unit', $unit)
                ->whereRaw($this->type === 'returnable' ? 'qty_dc_return > dc_return_entered' : 'qty_nrdc > nrdc_entered')->orderByDesc('id')->get(['id', 'lr_no', 'part_number'])->mapWithKeys(fn ($r) => [$r->id => "{$r->lr_no} - {$r->part_number}"])->all() : [],
            'transporters' => DB::table('str_transporters')->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }
}

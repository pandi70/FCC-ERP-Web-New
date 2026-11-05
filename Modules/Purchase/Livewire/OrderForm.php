<?php

namespace Modules\Purchase\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Models\SupplierPrice;
use Modules\Purchase\Services\PurchaseOrderService;
use Modules\Sales\Support\Money;

/**
 * Place, modify (before approval) or amend (after approval) a purchase order
 * (desktop "Purchase Order": Select Supplier, Part Number Selection, Check Price, Place PO, Amend).
 */
class OrderForm extends Component
{
    /** Supplier terms copied onto a new PO when the supplier is chosen (desktop Vendorotherdetails). */
    private const SUPPLIER_TERMS = ['price_basis_id', 'price_basis_location', 'payment_terms_id', 'insurance_id', 'freight_id', 'packing_id',
        'freight_forwarder', 'despatch_instruction', 'special_instruction', 'place_of_delivery', 'cgst', 'sgst', 'igst'];

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public string $mode = 'new'; // new | modify | amend

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<array<string, mixed>> */
    public array $lines = [];

    /** @var array{gst_na: bool, below_mov: bool} */
    public array $confirm = ['gst_na' => false, 'below_mov' => false];

    public string $amendReason = '';

    public function mount(?PurchaseOrder $order = null): void
    {
        Gate::authorize('purchase.orders.create');
        if ($order !== null) {
            abort_unless($order->editable() || $order->amendable(), 403);
            $this->orderId = $order->id;
            $this->mode = $order->editable() ? 'modify' : 'amend';
            $this->form = collect($order->only(PurchaseOrderService::FIELDS))->map(fn ($v) => is_bool($v) ? $v : (string) ($v ?? ''))->all();
            $this->form['po_date'] = $order->po_date->format('Y-m-d');
            $this->form['quote_date'] = (string) $order->quote_date?->format('Y-m-d');
            $this->lines = $order->lines->map(fn ($l) => ['part_number' => $l->part_number, 'qty' => (float) $l->qty, 'unit_value' => (float) $l->unit_value, 'due_date' => $l->due_date->format('Y-m-d')])->all();

            return;
        }
        $ship = config('fcc_purchase.ship_to');
        $this->form = ['po_date' => now()->toDateString(), 'po_type' => '0', 'po_for' => 'components', 'supplier_id' => (string) request()->query('supplier', ''),
            'currency_id' => (string) (array_search('INR', app(LookupService::class)->metaField('currency', 'code'), true) ?: ''), 'cgst' => '0', 'sgst' => '0', 'igst' => '0', 'tcs' => '0',
            'ship_company' => $ship['company'], 'ship_address1' => $ship['address1'], 'ship_address2' => $ship['address2'], 'ship_city' => $ship['city'],
            'ship_state' => $ship['state'], 'ship_pincode' => $ship['pincode'], 'ship_country' => $ship['country'],
            'development' => false, 'sample_order' => false, 'new_product_development' => false, 'premium_po' => false];
        $this->lines = [['part_number' => '', 'qty' => '', 'unit_value' => '', 'due_date' => '']];
        if ($this->form['supplier_id'] !== '') {
            $this->updatedFormSupplierId();
        }
    }

    /** Choosing the supplier brings its commercial terms and prices (desktop "Select Supplier"). */
    public function updatedFormSupplierId(): void
    {
        $supplier = Supplier::find($this->form['supplier_id'] ?: null);
        if ($supplier === null || $this->mode !== 'new') {
            return;
        }
        foreach (self::SUPPLIER_TERMS as $field) {
            $this->form[$field] = (string) ($supplier->{$field} ?? '');
        }
        $this->checkPrices();
    }

    /** A part number typed on a line gets the supplier's price. */
    public function updatedLines(mixed $value, string $key): void
    {
        [$i, $field] = explode('.', $key) + [1 => null];
        if ($field === 'part_number' && isset($this->lines[(int) $i])) {
            $price = $this->price(trim((string) $value));
            if ($price !== null) {
                $this->lines[(int) $i]['unit_value'] = (float) $price->unit_price;
                if (($this->lines[(int) $i]['due_date'] ?? '') === '' && $price->lead_time_days) {
                    $this->lines[(int) $i]['due_date'] = now()->addDays($price->lead_time_days)->toDateString();
                }
            }
        }
    }

    /** Desktop "Check Price": unit values from the supplier price list. */
    public function checkPrices(): void
    {
        foreach ($this->lines as $i => $line) {
            $price = $this->price(trim((string) $line['part_number']));
            if ($price !== null) {
                $this->lines[$i]['unit_value'] = (float) $price->unit_price;
            }
        }
    }

    public function addLine(): void
    {
        $this->lines[] = ['part_number' => '', 'qty' => '', 'unit_value' => '', 'due_date' => $this->lines[array_key_last($this->lines)]['due_date'] ?? ''];
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    public function save(PurchaseOrderService $service)
    {
        Gate::authorize('purchase.orders.create');
        $text = fn (int $max, bool $required = false) => [$required ? 'required' : 'nullable', 'string', "max:{$max}"];
        $this->validate([
            'form.po_date' => ['required', 'date'], 'form.po_type' => ['required', 'in:'.implode(',', array_keys(config('fcc_purchase.po_types')))],
            'form.po_for' => ['required', 'in:'.implode(',', array_keys(config('fcc_purchase.po_for')))], 'form.supplier_id' => ['required', 'integer'],
            'form.quote_ref' => $text(50, true), 'form.quote_date' => ['nullable', 'date'], 'form.currency_id' => ['required', 'integer'],
            'form.nature_of_purchase' => $text(40),
            'form.ship_company' => $text(100, true), 'form.ship_address1' => $text(120, true), 'form.ship_address2' => $text(120, true), 'form.ship_city' => $text(50, true),
            'form.ship_state' => $text(50, true), 'form.ship_pincode' => $text(10, true), 'form.ship_country' => $text(40, true),
            'form.cgst' => ['required', 'numeric', 'min:0', 'max:100'], 'form.sgst' => ['required', 'numeric', 'min:0', 'max:100'], 'form.igst' => ['required', 'numeric', 'min:0', 'max:100'],
            'form.tcs' => ['nullable', 'numeric', 'min:0', 'max:10'], 'form.freight_value' => ['nullable', 'numeric', 'min:0'], 'form.packing_value' => ['nullable', 'numeric', 'min:0'],
            'form.notes' => $text(2000), 'form.price_basis_location' => $text(40), 'form.freight_forwarder' => $text(60), 'form.despatch_instruction' => $text(150),
            'form.special_instruction' => $text(150), 'form.place_of_delivery' => $text(60), 'form.mode_of_transport' => $text(40), 'form.test_certificate' => $text(60),
            'lines' => ['required', 'array', 'min:1'], 'lines.*.part_number' => ['required', 'string', 'max:60'], 'lines.*.qty' => ['required', 'numeric'],
            'lines.*.unit_value' => ['required', 'numeric'], 'lines.*.due_date' => ['required', 'date'],
        ], [], ['form.quote_ref' => 'quote reference', 'form.supplier_id' => 'supplier', 'lines.*.part_number' => 'part number', 'lines.*.qty' => 'quantity',
            'lines.*.unit_value' => 'unit value', 'lines.*.due_date' => 'due date']);

        $header = array_map(fn ($v) => $v === '' ? null : $v, $this->form);
        $header['tcs'] ??= 0;
        $lines = array_map(fn ($l) => ['part_number' => trim((string) $l['part_number'])] + $l, $this->lines);
        $order = match ($this->mode) {
            'new' => $service->place($header, $lines, $this->confirm, auth()->user(), app(UnitContext::class)->id()),
            'modify' => $service->update(PurchaseOrder::findOrFail($this->orderId), $header, $lines, $this->confirm),
            'amend' => $service->amend(PurchaseOrder::findOrFail($this->orderId), $header, $lines, $this->confirm, $this->amendReason, auth()->user()),
        };
        session()->flash('status', match ($this->mode) {
            'new' => "PO {$order->po_no} placed and sent for approval.",
            'modify' => "PO {$order->po_no} changed.",
            'amend' => "Amendment {$order->po_no} created and sent for approval.",
        });

        return $this->redirectRoute('purchase.orders.show', $order);
    }

    public function render(LookupService $lookups): View
    {
        $supplier = Supplier::find($this->form['supplier_id'] ?: null);
        $parts = DB::table('bom_part_numbers')->whereIn('part_number', array_filter(array_map(fn ($l) => trim((string) $l['part_number']), $this->lines)))
            ->get(['part_number', 'description', 'uom', 'approval_status'])->keyBy('part_number');
        $total = '0';
        foreach ($this->lines as $l) {
            if (is_numeric($l['qty']) && is_numeric($l['unit_value'])) {
                $total = Money::sum([$total, Money::lineValue((string) $l['qty'], (string) $l['unit_value'], '0')]);
            }
        }

        return view('purchase::livewire.order-form', [
            'order' => $this->orderId ? PurchaseOrder::find($this->orderId) : null,
            'supplier' => $supplier, 'parts' => $parts, 'total' => $total,
            'suppliers' => Supplier::query()->where('is_approved', true)->where('is_inactive', false)->where('status', 'active')
                ->orWhere('id', (int) ($this->form['supplier_id'] ?: 0))->orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all(),
            'currencies' => $lookups->metaField('currency', 'code'), 'priceBases' => $lookups->options('price_basis'),
            'paymentTerms' => $lookups->options('payment_terms'), 'charges' => $lookups->options('misc_expense'),
        ]);
    }

    private function price(string $part): ?SupplierPrice
    {
        $supplierId = (int) ($this->form['supplier_id'] ?? 0);

        return $part === '' || $supplierId === 0 ? null : SupplierPrice::where('supplier_id', $supplierId)->where('part_number', $part)->first();
    }
}

<?php

namespace Modules\Purchase\Livewire;

use App\Support\UnitContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Json;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Models\SupplierPrice;
use Modules\Purchase\Services\PurchaseOrderService;
use Modules\Purchase\Services\SubcontractService;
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

    public string $amendReasonCode = '';

    /** Nature the PO was saved with: an old PO keeps it even when the list no longer offers it. */
    #[Locked]
    public string $savedNature = '';

    /** Shop order this PO serves (desktop soorderno). */
    #[Locked]
    public string $shopOrderNo = '';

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
            $this->savedNature = (string) $order->nature_of_purchase;
            $this->shopOrderNo = (string) $order->shop_order_no;
            $this->normaliseRates();
            $this->lines = $order->lines->map(fn ($l) => ['part_number' => $l->part_number, 'qty' => (float) $l->qty, 'unit_value' => (float) $l->unit_value, 'due_date' => $l->due_date->format('Y-m-d')])->all();

            return;
        }
        $ship = config('fcc_purchase.ship_to');
        $this->form = ['po_date' => now()->toDateString(), 'po_type' => '0', 'po_for' => 'components', 'supplier_id' => (string) request()->query('supplier', ''),
            'currency_id' => (string) (array_search('INR', app(LookupService::class)->metaField('currency', 'code'), true) ?: ''), 'cgst' => '0', 'sgst' => '0', 'igst' => '0', 'tcs' => '0',
            'ship_company' => $ship['company'], 'ship_address1' => $ship['address1'], 'ship_address2' => $ship['address2'], 'ship_city' => $ship['city'],
            'ship_state' => $ship['state'], 'ship_pincode' => $ship['pincode'], 'ship_country' => $ship['country'],
            'development' => false, 'sample_order' => false, 'new_product_development' => false, 'premium_po' => false, 'direct_p_part' => false];
        $this->lines = [['part_number' => '', 'qty' => '', 'unit_value' => '', 'due_date' => '']];
        if (in_array((int) request()->query('type', 0), config('fcc_stores.subcontract_po_types'), true)) {
            $this->form['po_type'] = (string) request()->query('type');
        }
        $request = app(SubcontractService::class)->prefill(app(UnitContext::class)->id(), (string) request()->query('shop_order', ''));
        if ($request !== null) {
            $this->shopOrderNo = (string) request()->query('shop_order');
            $this->form['po_type'] = '2';
            $this->form['po_for'] = 'shoporder';
            $this->form['notes'] = $request['notes'];
            $this->lines = [['part_number' => $request['part_number'], 'qty' => $request['qty'], 'unit_value' => '', 'due_date' => $request['due_date']]];
        }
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
            $value = (string) ($supplier->{$field} ?? '');
            $this->form[$field] = $value === '' && in_array($field, ['cgst', 'sgst', 'igst'], true) ? '0' : $value; // no GST given = nil
        }
        $this->normaliseRates();
        $this->checkPrices();
    }

    /** PO type or PO for changed: a nature of purchase the new pair does not allow is cleared. */
    public function updatedForm(mixed $value, string $key): void
    {
        if (in_array($key, ['po_type', 'po_for'], true) && ! array_key_exists((string) ($this->form['nature_of_purchase'] ?? ''), $this->natureOptions())) {
            $this->form['nature_of_purchase'] = '';
        }
    }

    /**
     * Natures of purchase a PO may use (desktop Purchase Order, GRNNatureofpurchase enabled for the PO kind):
     * Supplier POs for resources are miscellaneous purchases, other Supplier POs inventory.
     *
     * @return array<string, string> code => description
     */
    public static function natures(mixed $poType, mixed $poFor): array
    {
        $kind = match ((int) $poType) {
            0 => $poFor === 'resources' ? 'miscellaneous' : 'inventory',
            1 => 'miscellaneous',
            2 => 'subcontract',
            3 => 'import',
            4, 5 => 'subcontract_import',
            6, 7, 8 => 'merchant',
            9, 10 => 'csp',
            default => 'inventory',
        };

        return DB::table('pur_natures')->get(['code', 'description', 'po_kinds'])
            ->filter(fn ($n) => in_array($kind, json_decode((string) $n->po_kinds, true) ?: [], true))
            ->sortBy('description', SORT_NATURAL | SORT_FLAG_CASE)->pluck('description', 'code')->all();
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

    /**
     * Type-ahead for a line's part number or description: part numbers the PO for allows, matching the text.
     *
     * @return list<array{value: string, label: string, meta: string}>
     */
    #[Json]
    public function searchParts(string $term, string $by = 'number'): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }
        $column = $by === 'description' ? 'pn.description' : 'pn.part_number';

        return self::partsFor((string) ($this->form['po_for'] ?? 'components'))
            ->where(fn ($w) => collect(preg_split('/\s+/', $term))->each(fn ($word) => $w->where($column, 'like', '%'.$word.'%')))
            ->orderByRaw($by === 'description' ? 'pn.description' : 'LENGTH(pn.part_number), pn.part_number')->limit(25)
            ->get(['pn.part_number', 'pn.description', 'pn.uom', 'pn.approval_status'])
            ->map(fn ($p) => ['value' => $p->part_number, 'label' => (string) $p->description,
                'meta' => trim($p->uom.($p->approval_status !== 'approved' ? ' · '.str_replace('_', ' ', $p->approval_status) : ''), ' ·')])
            ->all();
    }

    /**
     * Part numbers a PO for may carry (desktop Purchase Order part selection): Resource takes resource (R) part codes,
     * Customer Supplier Parts the customer (C) codes the customer supplies, the others every other code not customer-supplied.
     */
    public static function partsFor(string $poFor): Builder
    {
        $supplied = 'pc.extra->PartCodeMaster->partsupplied';

        return DB::table('bom_part_numbers as pn')->leftJoin('bom_part_codes as pc', 'pc.part_code', '=', 'pn.part_code')
            ->when($poFor === 'resources', fn ($q) => $q->where('pc.kind', 'R'))
            ->when($poFor === 'csp', fn ($q) => $q->where('pc.kind', 'C')->where($supplied, '1'))
            ->when(! in_array($poFor, ['resources', 'csp'], true), fn ($q) => $q
                ->where(fn ($w) => $w->whereNull('pc.kind')->orWhere('pc.kind', '!=', 'R'))
                ->where(fn ($w) => $w->whereNull($supplied)->orWhere($supplied, '!=', '1')));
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
            'form.po_date' => ['required', 'date'], 'form.po_type' => ['required', 'in:'.implode(',', array_keys(self::orderableTypes()))],
            'form.po_for' => ['required', 'in:'.implode(',', array_keys(config('fcc_purchase.po_for')))], 'form.supplier_id' => ['required', 'integer'],
            'form.quote_ref' => $text(50, true), 'form.quote_date' => ['nullable', 'date'], 'form.currency_id' => ['required', 'integer'],
            'form.nature_of_purchase' => ['nullable', 'string', 'max:40', function ($attr, $value, $fail) {
                if (! array_key_exists((string) $value, $this->natureOptions())) {
                    $fail('This nature of purchase is not allowed for the PO type.');
                }
            }],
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

        $wanted = array_unique(array_map(fn ($l) => trim((string) $l['part_number']), $this->lines));
        $known = DB::table('bom_part_numbers')->whereIn('part_number', $wanted)->pluck('part_number')->all();
        $allowed = self::partsFor($this->form['po_for'])->whereIn('pn.part_number', $known)->pluck('pn.part_number')->all();
        foreach ($this->lines as $i => $l) {
            $part = trim((string) $l['part_number']);
            if ($this->shopOrderNo === '' && in_array($part, $known, true) && ! in_array($part, $allowed, true)) {
                $this->addError("lines.{$i}.part_number", 'Not a '.config('fcc_purchase.po_for')[$this->form['po_for']].' part number. Change PO for or the part.');
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return null;
        }

        $header = array_map(fn ($v) => $v === '' ? null : $v, $this->form);
        $header['tcs'] ??= 0;
        $header['shop_order_no'] = $this->shopOrderNo ?: null;
        $lines = array_map(fn ($l) => ['part_number' => trim((string) $l['part_number'])] + $l, $this->lines);
        $order = match ($this->mode) {
            'new' => $service->place($header, $lines, $this->confirm, auth()->user(), app(UnitContext::class)->id()),
            'modify' => $service->update(PurchaseOrder::findOrFail($this->orderId), $header, $lines, $this->confirm),
            'amend' => $service->amend(PurchaseOrder::findOrFail($this->orderId), $header, $lines, $this->confirm, $this->amendReason, auth()->user(), $this->amendReasonCode !== '' ? (int) $this->amendReasonCode : null),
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
            'suppliers' => Supplier::query()->where('is_inactive', false)->where('status', 'active')
                ->orWhere('id', (int) ($this->form['supplier_id'] ?: 0))->orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all(),
            'currencies' => $lookups->metaField('currency', 'code'), 'priceBases' => $lookups->options('price_basis'),
            'paymentTerms' => $lookups->options('payment_terms'), 'charges' => $lookups->options('misc_expense'),
            'natures' => $this->natureOptions(),
            'rates' => collect(config('fcc_purchase.tax_rates'))->map(fn ($list, $tax) => $this->choices($tax, array_map(fn ($r) => self::rateKey($r), $list),
                fn ($r) => (float) $r === 0.0 ? 'Not Applicable (0%)' : strtoupper($tax).' @ '.$r.'%'))->all(),
            'forwarders' => $this->choices('freight_forwarder', config('fcc_purchase.freight_forwarders')),
            'testCertificates' => $this->choices('test_certificate', config('fcc_purchase.test_certificates')),
            'transportModes' => $this->choices('mode_of_transport', config('fcc_purchase.modes_of_transport')),
            'suggestions' => collect(['place_of_delivery', 'price_basis_location', 'despatch_instruction', 'special_instruction'])
                ->mapWithKeys(fn ($c) => [$c => self::usedBefore($c)])->all(),
            'amendReasons' => DB::table('pur_amend_reasons')->where('is_active', true)->orderBy('code')->pluck('description', 'code')->all(),
        ]);
    }

    /** Tax rates as the dropdowns key them: 9.00 -> "9", 2.50 -> "2.5". */
    public static function rateKey(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
    }

    private function normaliseRates(): void
    {
        foreach (['cgst', 'sgst', 'igst', 'tcs'] as $field) {
            if (($this->form[$field] ?? '') !== '') {
                $this->form[$field] = self::rateKey($this->form[$field]);
            }
        }
    }

    /**
     * Dropdown options: the configured list plus the PO's current value when it is not in it.
     *
     * @param  list<string|float|int>  $list
     * @return array<string, string>
     */
    private function choices(string $field, array $list, ?callable $label = null): array
    {
        $options = [];
        foreach ($list as $v) {
            $options[(string) $v] = $label ? $label($v) : (string) $v;
        }
        $current = (string) ($this->form[$field] ?? '');
        if ($current !== '' && ! isset($options[$current])) {
            $options[$current] = $label ? $label($current) : $current;
        }

        return $options;
    }

    /** Text values used before on POs and suppliers (at least twice), offered as suggestions. @return list<string> */
    private static function usedBefore(string $column): array
    {
        $values = [];
        foreach (['pur_orders', 'pur_suppliers'] as $table) {
            foreach (DB::table($table)->whereNotNull($column)->where($column, '!=', '')->selectRaw("TRIM({$column}) as v, COUNT(*) as n")->groupBy('v')->get() as $row) {
                $values[$row->v] = ($values[$row->v] ?? 0) + $row->n;
            }
        }
        $values = array_keys(array_filter($values, fn ($n, $v) => $n >= 2 && mb_strlen((string) $v) >= 2, ARRAY_FILTER_USE_BOTH));
        natcasesort($values);

        return array_values($values);
    }

    /** Natures for the form's PO type and PO for, plus the one an old PO already has. @return array<string, string> */
    private function natureOptions(): array
    {
        $options = self::natures($this->form['po_type'] ?? 0, $this->form['po_for'] ?? 'components');
        if ($this->savedNature !== '' && ! isset($options[$this->savedNature])) {
            $options[$this->savedNature] = DB::table('pur_natures')->where('code', $this->savedNature)->value('description') ?? $this->savedNature;
        }

        return $options;
    }

    /** PO types a new PO can be placed with (the ones with a letter for the PO number). @return array<int, array> */
    public static function orderableTypes(): array
    {
        return array_filter(config('fcc_purchase.po_types'), fn ($t) => $t[1] !== null);
    }

    private function price(string $part): ?SupplierPrice
    {
        $supplierId = (int) ($this->form['supplier_id'] ?? 0);

        return $part === '' || $supplierId === 0 ? null : SupplierPrice::where('supplier_id', $supplierId)->where('part_number', $part)->first();
    }
}

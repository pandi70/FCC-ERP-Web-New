@php
    $grid = 'display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px 16px';
    $text = fn (string $f, string $label, int $max = 100, bool $required = false, string $span = '') => '<div class="form-group"'.($span ? ' style="grid-column:'.$span.'"' : '').'><label>'.e($label).($required ? ' *' : '').'</label>'
        .'<input type="text" class="form-control" maxlength="'.$max.'" wire:model="form.'.$f.'">'.($errors->has('form.'.$f) ? '<span class="error">'.e($errors->first('form.'.$f)).'</span>' : '').'</div>';
    $num = fn (string $f, string $label) => '<div class="form-group"><label>'.e($label).'</label><input type="number" step="any" class="form-control" wire:model.live.debounce.400ms="form.'.$f.'">'
        .($errors->has('form.'.$f) ? '<span class="error">'.e($errors->first('form.'.$f)).'</span>' : '').'</div>';
    $select = fn (string $f, string $label, array $options, bool $live = false) => '<div class="form-group"><label>'.e($label).'</label><select class="form-control" wire:model'.($live ? '.live' : '').'="form.'.$f.'"><option value="">—</option>'
        .collect($options)->map(fn ($n, $v) => '<option value="'.e($v).'">'.e($n).'</option>')->implode('').'</select>'.($errors->has('form.'.$f) ? '<span class="error">'.e($errors->first('form.'.$f)).'</span>' : '').'</div>';
    $currencyCode = $currencies[$form['currency_id'] ?? ''] ?? '';
@endphp
<div x-data="{ tab: 'lines' }">
    <div class="toolbar" style="margin-bottom:16px;justify-content:space-between">
        <a href="{{ $order ? route('purchase.orders.show', $order) : route('purchase.orders.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a>
        @if ($order)<span class="badge {{ $mode === 'amend' ? 'badge-yellow' : 'badge-gray' }}" style="font-size:.85rem">{{ $mode === 'amend' ? 'Amending '.$order->po_no.' (new PO no. on save)' : 'Modifying '.$order->po_no }}</span>@endif
    </div>
    @if ($errors->has('po'))<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first('po') }}</div>
    @elseif ($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-file-invoice-dollar"></i>{{ $mode === 'new' ? 'New purchase order' : ($mode === 'amend' ? 'Amend purchase order' : 'Modify purchase order') }}</h2></div>
        <div class="card-body">
            <div style="{{ $grid }}">
                <div class="form-group" style="grid-column:span 2"><label>Supplier *</label>
                    <select class="form-control" wire:model.live="form.supplier_id" @disabled($mode !== 'new')><option value="">—</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                    @if ($supplier && $supplier->orderBlock())<span class="error">{{ $supplier->orderBlock() }}</span>@endif
                    @if ($supplier?->end_user_details_required)<small class="muted">End user &amp; final destination required for this supplier: give them in the notes.</small>@endif
                    @error('form.supplier_id')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>PO type *</label>
                    <select class="form-control" wire:model.live="form.po_type" @disabled($mode !== 'new')>@foreach (config('fcc_purchase.po_types') as $code => $t)<option value="{{ $code }}">{{ $t[0] }}</option>@endforeach</select>
                    @error('form.po_type')<span class="error">{{ $message }}</span>@enderror</div>
                {!! $select('po_for', 'PO for *', config('fcc_purchase.po_for')) !!}
                <div class="form-group"><label>PO date *</label><input type="date" class="form-control" wire:model.live="form.po_date" @disabled($mode !== 'new')>@error('form.po_date')<span class="error">{{ $message }}</span>@enderror</div>
                {!! $select('currency_id', 'Currency *', $currencies) !!}
                {!! $text('quote_ref', 'Quote reference', 50, true) !!}
                <div class="form-group"><label>Quote date</label><input type="date" class="form-control" wire:model="form.quote_date"></div>
                {!! $text('nature_of_purchase', 'Nature of purchase', 40) !!}
            </div>
            <div class="toolbar" style="margin-top:8px">
                <label class="form-check"><input type="checkbox" wire:model="form.development"> <span>Development</span></label>
                <label class="form-check"><input type="checkbox" wire:model="form.sample_order"> <span>First article (sample)</span></label>
                <label class="form-check"><input type="checkbox" wire:model="form.new_product_development"> <span>New product development</span></label>
                <label class="form-check"><input type="checkbox" wire:model="form.premium_po"> <span>I confirm that this PO has a premium price</span></label>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header" style="gap:6px;justify-content:flex-start;flex-wrap:wrap">
            @foreach (['lines' => 'Part numbers', 'terms' => 'Commercial terms', 'ship' => 'Ship to address', 'notes' => 'Notes'] as $k => $label)
                <button type="button" class="btn btn-sm" x-on:click="tab = '{{ $k }}'" :class="tab === '{{ $k }}' ? 'btn-accent' : 'btn-outline'">{{ $label }}</button>
            @endforeach
        </div>
        <div class="card-body">
            <div x-show="tab === 'lines'">
                <div class="toolbar" style="justify-content:space-between;margin-bottom:8px">
                    <span class="muted">Up to {{ config('fcc_purchase.max_lines') }} lines. Unit values come from the supplier price list (Supplier Price &amp; Leadtime).</span>
                    <button type="button" class="btn btn-outline btn-sm" wire:click="checkPrices" @disabled(! $supplier)><i class="fa-solid fa-tags"></i> Check prices</button>
                </div>
                <div class="table-wrap">
                    <table class="list">
                        <thead><tr><th class="num">#</th><th>Part number *</th><th>Description</th><th>UOM</th><th class="num">Qty *</th><th class="num">Unit value * ({{ $currencyCode }})</th><th>Due date *</th><th class="num">Total</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($lines as $i => $l)
                            @php
                                $pn = $parts[trim((string) $l['part_number'])] ?? null;
                                $lineTotal = is_numeric($l['qty']) && is_numeric($l['unit_value']) ? \Modules\Sales\Support\Money::lineValue((string) $l['qty'], (string) $l['unit_value'], '0') : null;
                            @endphp
                            <tr wire:key="line-{{ $i }}">
                                <td class="num">{{ $i + 1 }}</td>
                                <td><input type="text" class="form-control" style="min-width:170px" wire:model.live.debounce.500ms="lines.{{ $i }}.part_number">@error("lines.$i.part_number")<span class="error">{{ $message }}</span>@enderror</td>
                                <td>{{ \Illuminate\Support\Str::limit((string) ($pn->description ?? ''), 50) }} @if (! $pn && trim((string) $l['part_number']) !== '')<span class="error">Not in the part number master</span>@endif</td>
                                <td>{{ $pn->uom ?? '' }}</td>
                                <td><input type="number" step="any" class="form-control" style="max-width:100px" wire:model.live.debounce.500ms="lines.{{ $i }}.qty">@error("lines.$i.qty")<span class="error">{{ $message }}</span>@enderror</td>
                                <td><input type="number" step="any" class="form-control" style="max-width:120px" wire:model.live.debounce.500ms="lines.{{ $i }}.unit_value">@error("lines.$i.unit_value")<span class="error">{{ $message }}</span>@enderror</td>
                                <td><input type="date" class="form-control" wire:model="lines.{{ $i }}.due_date">@error("lines.$i.due_date")<span class="error">{{ $message }}</span>@enderror</td>
                                <td class="num">{{ $lineTotal !== null ? \Modules\Sales\Support\Money::format($lineTotal) : '' }}</td>
                                <td><button type="button" class="btn btn-sm btn-outline" wire:click="removeLine({{ $i }})" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="7" class="strong">PO total value ({{ $currencyCode }}, before tax)</td><td class="num strong">{{ \Modules\Sales\Support\Money::format($total) }}</td><td></td></tr></tfoot>
                    </table>
                </div>
                @error('lines')<span class="error">{{ $message }}</span>@enderror
                <button type="button" class="btn btn-outline btn-sm" style="margin-top:8px" wire:click="addLine" @disabled(count($lines) >= config('fcc_purchase.max_lines'))><i class="fa-solid fa-plus"></i> Add line</button>
            </div>
            <div x-show="tab === 'terms'" x-cloak style="{{ $grid }}">
                {!! $select('price_basis_id', 'Price basis', $priceBases) !!}
                {!! $text('price_basis_location', 'Price basis location', 40) !!}
                {!! $select('payment_terms_id', 'Payment terms', $paymentTerms) !!}
                {!! $select('insurance_id', 'Insurance', $charges) !!}
                {!! $select('freight_id', 'Freight', $charges) !!}
                {!! $num('freight_value', 'Freight value') !!}
                {!! $select('packing_id', 'Packing & carriage', $charges) !!}
                {!! $num('packing_value', 'Packing value') !!}
                {!! $text('freight_forwarder', 'Freight forwarder', 60) !!}
                {!! $text('mode_of_transport', 'Mode of transport', 40) !!}
                {!! $text('place_of_delivery', 'Place of delivery', 60) !!}
                {!! $text('test_certificate', 'Test certificate', 60) !!}
                {!! $num('cgst', 'CGST %') !!}
                {!! $num('sgst', 'SGST %') !!}
                {!! $num('igst', 'IGST %') !!}
                {!! $num('tcs', 'TCS %') !!}
                {!! $text('despatch_instruction', 'Despatch instruction', 150, false, '1/-1') !!}
                {!! $text('special_instruction', 'Special instruction', 150, false, '1/-1') !!}
            </div>
            <div x-show="tab === 'ship'" x-cloak style="{{ $grid }}">
                {!! $text('ship_company', 'Company name', 100, true, '1/-1') !!}
                {!! $text('ship_address1', 'Address 1', 120, true, 'span 2') !!}
                {!! $text('ship_address2', 'Address 2', 120, true, 'span 2') !!}
                {!! $text('ship_city', 'City', 50, true) !!}
                {!! $text('ship_state', 'State', 50, true) !!}
                {!! $text('ship_pincode', 'Pincode', 10, true) !!}
                {!! $text('ship_country', 'Country', 40, true) !!}
            </div>
            <div x-show="tab === 'notes'" x-cloak>
                <textarea class="form-control" rows="5" maxlength="2000" wire:model="form.notes" placeholder="PO notes"></textarea>
            </div>
        </div>
    </div>

    @if ($errors->has('confirm.gst_na') || $errors->has('confirm.below_mov') || $confirm['gst_na'] || $confirm['below_mov'])
        <div class="card"><div class="card-body">
            @if ($errors->has('confirm.gst_na') || $confirm['gst_na'])
                <label class="form-check"><input type="checkbox" wire:model="confirm.gst_na"> <span>All GST are not applicable for this PO, continue</span></label>
                @error('confirm.gst_na')<span class="error">{{ $message }}</span>@enderror
            @endif
            @if ($errors->has('confirm.below_mov') || $confirm['below_mov'])
                <label class="form-check" style="margin-top:6px"><input type="checkbox" wire:model="confirm.below_mov"> <span>Total is below the supplier's minimum order value, continue</span></label>
                @error('confirm.below_mov')<span class="error">{{ $message }}</span>@enderror
            @endif
        </div></div>
    @endif

    @if ($mode === 'amend')
        <div class="card"><div class="card-body">
            <div class="form-group"><label>Amendment remarks *</label><input type="text" class="form-control" maxlength="150" wire:model="amendReason" placeholder="What changes and why">@error('amend_reason')<span class="error">{{ $message }}</span>@enderror</div>
        </div></div>
    @endif

    <div class="toolbar" style="justify-content:flex-end;margin-top:12px">
        <a href="{{ $order ? route('purchase.orders.show', $order) : route('purchase.orders.index') }}" class="btn btn-outline">Cancel</a>
        <button type="button" class="btn btn-accent" wire:click="save" wire:loading.attr="disabled">
            <i class="fa-solid fa-paper-plane"></i> {{ $mode === 'new' ? 'Place PO' : ($mode === 'amend' ? 'Save amendment' : 'Save changes') }}
        </button>
    </div>
</div>

@php
    $err = fn (string $f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '';
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
@endphp
<div>
    <div class="toolbar" style="margin-bottom:14px"><a href="{{ route('stores.grns.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <form wire:submit="save">
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-truck-ramp-box"></i>Goods Receipt Note</h2></div>
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> GRN not saved. Kindly correct:
                        <ul style="margin:4px 0 0 18px">@foreach (array_unique($errors->all()) as $m)<li>{{ $m }}</li>@endforeach</ul></div>
                @endif
                @if ($openMonth->lt(now()->startOfMonth()))
                    <div class="alert alert-danger"><i class="fa-solid fa-calendar-xmark"></i> Stock is open for {{ $openMonth->format('M Y') }} only. Close the stock month (Stores &rsaquo; Store Stock Closing) before entering a GRN dated after {{ $openMonth->copy()->endOfMonth()->format('d-m-Y') }}.</div>
                @endif
                @error('po')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                @error('stock')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                <div class="fgrid">
                    <div class="form-group" style="grid-column:span 2"><label>PO number *</label>
                        <select class="form-control" wire:model.live="orderId"><option value="">Select an open approved PO</option>
                            @foreach ($orders as $o)<option value="{{ $o->id }}">{{ $o->po_no }} - {{ $o->supplier->name }}</option>@endforeach</select>{!! $err('orderId') !!}</div>
                    <div class="form-group"><label>GRN date *</label><input type="date" class="form-control" wire:model="form.grn_date"><small class="muted">Open month: {{ $openMonth->format('M Y') }}</small>{!! $err('form.grn_date') !!}</div>
                    <div class="form-group"><label>Invoice / DC number *</label><input type="text" class="form-control" maxlength="40" wire:model="form.invoice_no">{!! $err('form.invoice_no') !!}</div>
                    <div class="form-group"><label>Invoice / DC date *</label><input type="date" class="form-control" wire:model="form.invoice_date">{!! $err('form.invoice_date') !!}</div>
                    <div class="form-group"><label>Gate serial number *</label><input type="text" class="form-control" maxlength="20" wire:model="form.gate_no">{!! $err('form.gate_no') !!}</div>
                    <div class="form-group"><label>Gate entry date *</label><input type="date" class="form-control" wire:model="form.gate_date">{!! $err('form.gate_date') !!}</div>
                    <div class="form-group"><label>Transporter</label><select class="form-control" wire:model="form.transporter_id"><option value="">—</option>@foreach ($transporters as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>{!! $err('form.transporter_id') !!}</div>
                    <div class="form-group"><label>LR number</label><input type="text" class="form-control" maxlength="40" wire:model="form.lr_no">{!! $err('form.lr_no') !!}</div>
                    <div class="form-group" style="grid-column:span 2"><label>Remarks by Stores</label><input type="text" class="form-control" maxlength="500" wire:model="form.stores_remarks">{!! $err('form.stores_remarks') !!}</div>
                </div>
                @if ($order)
                    <p class="muted" style="margin-top:12px">{{ $order->supplier->code }} - {{ $order->supplier->name }} &middot; {{ $order->typeLabel() }} &middot; PO date {{ $order->po_date->format('d-m-Y') }}@if ($order->notes) &middot; PO notes: {{ \Illuminate\Support\Str::limit($order->notes, 120) }}@endif</p>
                @endif
            </div>
        </div>

        @if ($order)
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-list"></i>Pending lines</h2><span class="muted">Leave the quantity empty for lines not received. Casting numbers are given on save.</span></div>
                <div class="table-wrap">
                    <table class="list">
                        <thead><tr><th class="num">PO S.no</th><th>Part number</th><th>Description</th><th>Unit</th><th class="num">Pending qty</th><th class="num">Received qty</th><th>Heat / batch no</th><th class="num">Weight</th><th>HS code</th></tr></thead>
                        <tbody>
                        @foreach ($order->lines as $l)
                            @continue(! isset($lines[$l->line_no]))
                            <tr wire:key="l{{ $l->line_no }}">
                                <td class="num">{{ $l->line_no }}</td><td class="strong">{{ $l->part_number }}</td><td class="wrap">{{ \Illuminate\Support\Str::limit((string) $l->description, 70) }}</td><td>{{ $l->uom }}</td>
                                <td class="num">{{ $qty((float) $l->qty - (float) $l->received_qty) }}</td>
                                <td><input type="number" step="any" min="0" class="form-control" style="max-width:110px" wire:model="lines.{{ $l->line_no }}.qty">{!! $err("lines.{$l->line_no}.qty") !!}</td>
                                <td><input type="text" class="form-control" maxlength="40" wire:model="lines.{{ $l->line_no }}.batch_no">{!! $err("lines.{$l->line_no}.batch_no") !!}</td>
                                <td><input type="number" step="any" min="0" class="form-control" style="max-width:100px" wire:model="lines.{{ $l->line_no }}.weight">{!! $err("lines.{$l->line_no}.weight") !!}</td>
                                <td><input type="text" class="form-control" maxlength="20" wire:model="lines.{{ $l->line_no }}.hs_code">{!! $err("lines.{$l->line_no}.hs_code") !!}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @error('lines')<div class="card-body"><span class="error">{{ $message }}</span></div>@enderror
            </div>
            <div class="form-actions">
                <a href="{{ route('stores.grns.index') }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-accent" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i> Save GRN</button>
            </div>
        @endif
    </form>
</div>

@php
    $n = fn ($v) => (float) $v == 0.0 ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $err = fn (string $f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '';
    $canReturn = $d->dc_type !== 'non_returnable';
    $open = fn ($l) => (float) $l->qty - (float) $l->returned_qty - (float) $l->grn_qty * (float) $l->input_per_output;
@endphp
<div>
    <div class="toolbar" style="margin-bottom:14px;justify-content:space-between"><a href="{{ route('stores.dcs.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <a href="{{ route('stores.dcs.print', $d->id) }}" target="_blank" class="btn btn-outline btn-sm"><i class="fa-solid fa-print"></i> Print</a></div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['dc', 'stock', 'lines'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    <div class="welcome-banner"><div>
        <h2 class="wb-title">{{ $d->dc_no }} &middot; {{ $d->supplier_name }}</h2>
        <p class="wb-sub">{{ $types[$d->dc_type] ?? $d->dc_type }} &middot; {{ \Illuminate\Support\Carbon::parse($d->dc_date)->format('d-m-Y') }}@if ($d->po_no) &middot; PO {{ $d->po_no }}@endif @if ($d->grn_no) &middot; GRN {{ $d->grn_no }}@endif @if ($d->line_rejection_no) &middot; {{ $d->line_rejection_no }}@endif @if ($d->debit_note_no) &middot; Debit note {{ $d->debit_note_no }}@endif @if ($d->lr_no) &middot; LR {{ $d->lr_no }}@endif &middot; by {{ $d->created_by_code }}</p>
        @if ($d->remarks)<p class="wb-sub">{{ $d->remarks }}</p>@endif
    </div></div>
    <div class="card">
        <div class="table-wrap"><table class="list">
            <thead><tr><th class="num">S.no</th><th>Part number / description</th><th>Batch</th><th class="num">Qty</th><th class="num">Unit value</th>@if ($d->dc_type === 'subcontract')<th>Output part</th><th class="num">GRN qty</th>@endif @if ($canReturn)<th class="num">Returned</th><th class="num">Receive now</th>@endif</tr></thead>
            <tbody>@foreach ($lines as $l)<tr wire:key="l{{ $l->id }}"><td class="num">{{ $l->sno }}</td><td class="strong">{{ $l->part_number ?: $l->description }}</td><td>{{ $l->batch_no }}</td><td class="num">{{ $n($l->qty) }}</td><td class="num">{{ number_format((float) $l->unit_value, 2) }}</td>
                @if ($d->dc_type === 'subcontract')<td>{{ $l->output_part }}</td><td class="num">{{ $n($l->grn_qty) }}</td>@endif
                @if ($canReturn)<td class="num">{{ $n($l->returned_qty) }}</td><td>@if ($open($l) > 0.0005)@can('stores.dc')<input type="number" step="any" min="0" class="form-control" style="width:100px;margin-left:auto" wire:model="qty.{{ $l->id }}">{!! $err("lines.{$l->id}") !!}@endcan @endif</td>@endif</tr>@endforeach</tbody>
        </table></div>
    </div>
    @if ($canReturn)
        @can('stores.dc')
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-right-to-bracket"></i>DC reconciliation</h2><span class="muted">Enter the quantities above, then save.</span></div>
                <div class="card-body fgrid">
                    <div class="form-group"><label>Return date *</label><input type="date" class="form-control" wire:model="form.ret_date">{!! $err('form.ret_date') !!}{!! $err('ret_date') !!}</div>
                    <div class="form-group"><label>Supplier DC number *</label><input type="text" class="form-control" maxlength="40" wire:model="form.supplier_dc_no">{!! $err('form.supplier_dc_no') !!}{!! $err('supplier_dc_no') !!}</div>
                    <div class="form-group"><label>Supplier DC date</label><input type="date" class="form-control" wire:model="form.supplier_dc_date"></div>
                    <div class="form-group"><label>Transporter</label><select class="form-control" wire:model="form.transporter_id"><option value="">—</option>@foreach ($transporters as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach</select></div>
                    <div class="form-group" style="grid-column:span 3"><label>Reason{{ $d->dc_type === 'subcontract' ? ' *' : '' }}</label><input type="text" class="form-control" maxlength="200" wire:model="form.reason">{!! $err('reason') !!}</div>
                    <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="receive"><i class="fa-solid fa-floppy-disk"></i> Save return</button></div>
                </div>
            </div>
        @endcan
    @endif
    @if ($returns->isNotEmpty())
        <div class="card"><div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i>Returns</h2></div><div class="table-wrap"><table class="list"><thead><tr><th>Return no</th><th>Date</th><th>Supplier DC</th><th>Reason</th><th>By</th></tr></thead>
            <tbody>@foreach ($returns as $r)<tr><td class="strong">{{ $r->ret_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->ret_date)->format('d-m-Y') }}</td><td>{{ $r->supplier_dc_no }}</td><td>{{ $r->reason }}</td><td>{{ $r->created_by_code }}</td></tr>@endforeach</tbody></table></div></div>
    @endif
    @can('stores.dc')
        <div class="card"><div class="card-body fgrid"><div class="form-group"><label>E-way bill number</label><input type="text" class="form-control" maxlength="30" wire:model="eway"></div><div class="form-group" style="align-self:end"><button type="button" class="btn btn-outline" wire:click="saveEway">Save</button></div></div></div>
    @endcan
</div>

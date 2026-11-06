@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $err = fn (array $fields) => collect($fields)->map(fn ($f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '')->implode('');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['change', 'stock'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @can('stores.adjust')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-right-left"></i>Change part number</h2></div>
            <div class="card-body fgrid">
                <div class="form-group" style="grid-column:span 2" wire:key="f-{{ md5($form['from_part']) }}"><label>From part number *</label>@include('purchase::partials.combo', ['value' => $form['from_part'], 'by' => 'number', 'model' => 'form.from_part', 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.']){!! $err(['form.from_part', 'from_part']) !!}</div>
                <div class="form-group"><label>Quantity *</label><input type="number" step="any" min="0" class="form-control" wire:model="form.from_qty">{!! $err(['form.from_qty', 'from_qty']) !!}</div>
                <div class="form-group" style="grid-column:span 2" wire:key="t-{{ md5($form['to_part']) }}"><label>To part number *</label>@include('purchase::partials.combo', ['value' => $form['to_part'], 'by' => 'number', 'model' => 'form.to_part', 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.']){!! $err(['form.to_part', 'to_part']) !!}</div>
                <div class="form-group"><label>Quantity *</label><input type="number" step="any" min="0" class="form-control" wire:model="form.to_qty">{!! $err(['form.to_qty', 'to_qty']) !!}</div>
                <div class="form-group" style="grid-column:span 3"><label>Reason *</label><input type="text" class="form-control" maxlength="300" wire:model="form.remarks">{!! $err(['form.remarks', 'remarks']) !!}</div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Raise</button></div>
            </div>
        </div>
    @endcan
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Changes ({{ number_format($rows->total()) }})</h2></div>
        <div class="table-wrap"><table class="list"><thead><tr><th>Number</th><th>Date</th><th>From part</th><th class="num">Qty</th><th>To part</th><th class="num">Qty</th><th>Reason</th><th>Raised by</th><th>Implemented</th><th></th></tr></thead>
            <tbody>@forelse ($rows as $r)<tr wire:key="c{{ $r->id }}"><td class="strong">{{ $r->chg_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->chg_date)->format('d-m-Y') }}</td><td>{{ $r->from_part }}</td><td class="num">{{ $n($r->from_qty) }}</td><td>{{ $r->to_part }}</td><td class="num">{{ $n($r->to_qty) }}</td><td>{{ $r->remarks }}</td><td>{{ $r->raised_by_code }}</td>
                <td>{{ $r->approved_on ? \Illuminate\Support\Carbon::parse($r->approved_on)->format('d-m-Y').' '.$r->approved_by_code : '' }}</td>
                <td>@if (! $r->approved_on)@can('stores.approve')<button type="button" class="btn btn-sm btn-edit" wire:click="implement({{ $r->id }})" wire:confirm="Move the stock now?" title="Implement"><i class="fa-solid fa-check"></i></button>@endcan @endif</td></tr>
            @empty<tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-right-left"></i>No changes.</div></td></tr>@endforelse</tbody></table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

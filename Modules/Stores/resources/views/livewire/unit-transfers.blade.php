@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0')
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['transfer', 'stock', 'date'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @can('stores.adjust')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-arrow-right-arrow-left"></i>New unit transfer</h2></div>
            <div class="card-body fgrid">
                <div class="form-group" style="grid-column:span 2" wire:key="p-{{ md5($part) }}"><label>Part number *</label>@include('purchase::partials.combo', ['value' => $part, 'by' => 'number', 'model' => 'part', 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.'])@error('part')<span class="error">{{ $message }}</span>@enderror @error('part_number')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Quantity *</label><input type="number" step="any" min="0" class="form-control" wire:model="qty">@error('qty')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>To unit *</label><select class="form-control" wire:model="toUnit"><option value="">—</option>@foreach ($units as $id => $name)@if ($id !== $unit)<option value="{{ $id }}">{{ $name }}</option>@endif @endforeach</select>@error('toUnit')<span class="error">{{ $message }}</span>@enderror @error('to_unit')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="grid-column:span 3"><label>Remarks *</label><input type="text" class="form-control" maxlength="300" wire:model="remarks">@error('remarks')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Raise</button></div>
            </div>
        </div>
    @endcan
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Transfers ({{ number_format($rows->total()) }})</h2></div>
        <div class="table-wrap"><table class="list"><thead><tr><th>Number</th><th>Date</th><th>From</th><th>To</th><th>Part number</th><th class="num">Qty</th><th class="num">Unit value</th><th>Remarks</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($rows as $r)<tr wire:key="t{{ $r->id }}"><td class="strong">{{ $r->transfer_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->transfer_date)->format('d-m-Y') }}</td><td>{{ $units[$r->from_unit] ?? $r->from_unit }}</td><td>{{ $units[$r->to_unit] ?? $r->to_unit }}</td><td>{{ $r->part_number }}</td><td class="num">{{ $n($r->qty) }}</td><td class="num">{{ number_format((float) $r->unit_value, 2) }}</td><td>{{ $r->remarks }}</td>
                <td><span class="badge {{ ['badge-yellow', 'badge-green', 'badge-red'][$r->status] ?? 'badge-gray' }}">{{ ['In transit', 'Accepted', 'Refused'][$r->status] ?? '' }}</span></td>
                <td>@if ((int) $r->status === 0 && (int) $r->to_unit === $unit)@can('stores.approve')<div class="toolbar"><button type="button" class="btn btn-sm btn-edit" wire:click="decide({{ $r->id }}, true)" title="Accept"><i class="fa-solid fa-check"></i></button><button type="button" class="btn btn-sm btn-danger" wire:click="decide({{ $r->id }}, false)" title="Refuse"><i class="fa-solid fa-xmark"></i></button></div>@endcan @endif</td></tr>
            @empty<tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-arrow-right-arrow-left"></i>No unit transfers.</div></td></tr>@endforelse</tbody></table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

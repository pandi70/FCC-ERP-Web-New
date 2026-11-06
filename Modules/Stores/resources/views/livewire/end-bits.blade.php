@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0')
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['end_bit', 'stock'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @can('stores.adjust')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-scissors"></i>New end bit</h2></div>
            <div class="card-body fgrid">
                <div class="form-group" style="grid-column:span 2" wire:key="p-{{ md5($part) }}"><label>Part number *</label>@include('purchase::partials.combo', ['value' => $part, 'by' => 'number', 'model' => 'part', 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.'])@error('part')<span class="error">{{ $message }}</span>@enderror @error('part_number')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>End bit quantity *</label><input type="number" step="any" min="0" class="form-control" wire:model="qty">@error('qty')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="grid-column:span 2"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="remarks"></div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Raise</button></div>
            </div>
        </div>
    @endcan
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>End bits ({{ number_format($rows->total()) }})</h2></div>
        <div class="table-wrap"><table class="list"><thead><tr><th>Number</th><th>Part number</th><th class="num">Qty</th><th>Remarks</th><th>Raised by</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($rows as $r)<tr wire:key="e{{ $r->id }}"><td class="strong">{{ $r->eb_no }}</td><td>{{ $r->part_number }}</td><td class="num">{{ $n($r->qty) }}</td><td>{{ $r->remarks }}</td><td>{{ $r->raised_by_code }}</td>
                <td><span class="badge {{ ['badge-yellow', 'badge-green', 'badge-red'][$r->status] ?? 'badge-gray' }}">{{ ['Awaiting approval', 'Approved', 'Rejected'][$r->status] ?? '' }}</span></td>
                <td>@if ((int) $r->status === 0)@can('stores.approve')<div class="toolbar"><button type="button" class="btn btn-sm btn-edit" wire:click="decide({{ $r->id }}, true)" title="Approve"><i class="fa-solid fa-check"></i></button><button type="button" class="btn btn-sm btn-danger" wire:click="decide({{ $r->id }}, false)" title="Reject"><i class="fa-solid fa-xmark"></i></button></div>@endcan @endif</td></tr>
            @empty<tr><td colspan="7"><div class="empty-state"><i class="fa-solid fa-scissors"></i>No end bits.</div></td></tr>@endforelse</tbody></table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

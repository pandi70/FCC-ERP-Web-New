@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $err = fn (string ...$fields) => collect($fields)->map(fn ($f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '')->implode('');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['fg', 'lines', 'stock'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @can('stores.fg')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-boxes-packing"></i>New finish goods to components</h2></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Assembly order *</label><input type="text" class="form-control" placeholder="e.g. ISS2300021" wire:model.live.debounce.500ms="issNo">{!! $err('iss_no') !!}</div>
                <div class="form-group"><label>Date *</label><input type="date" class="form-control" wire:model="form.fg_date">{!! $err('form.fg_date', 'fg_date') !!}</div>
                <div class="form-group"><label>Quantity *</label><input type="number" step="any" min="0" class="form-control" wire:model="form.qty">{!! $err('form.qty', 'qty') !!}</div>
                <div class="form-group" style="align-self:end"><label style="display:flex;gap:6px;align-items:center"><input type="checkbox" wire:model="form.cancel_serial"> Cancel the serial</label></div>
                <div class="form-group" style="grid-column:1/-1"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="form.remarks"></div>
            </div>
            @if ($lines->isNotEmpty())
                <div class="table-wrap"><table class="list"><thead><tr><th class="num">S.no</th><th>Part number</th><th class="num">Issued</th><th class="num">Back to stock</th></tr></thead>
                    <tbody>@foreach ($lines as $l)<tr wire:key="l{{ $l->id }}"><td class="num">{{ $l->sno }}</td><td class="strong">{{ $l->part_number }}</td><td class="num">{{ $n($l->qty_issued) }}</td><td><input type="number" step="any" min="0" class="form-control" style="width:110px;margin-left:auto" wire:model="back.{{ $l->id }}"></td></tr>@endforeach</tbody></table></div>
                <div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Raise</button></div>
            @endif
        </div>
    @endcan
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Finish goods to components ({{ number_format($rows->total()) }})</h2>
            @can('stores.issue')<div class="toolbar"><label style="margin:0">Receive date</label><input type="date" class="form-control" wire:model="receiveOn">{!! $err('stores_on') !!}</div>@endcan</div>
        <div class="table-wrap"><table class="list"><thead><tr><th>Number</th><th>Date</th><th>Assembly order</th><th>Serial no</th><th class="num">Qty</th><th>Remarks</th><th>Raised by</th><th>Stores</th><th></th></tr></thead>
            <tbody>@forelse ($rows as $r)<tr wire:key="f{{ $r->id }}"><td class="strong">{{ $r->fg_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->fg_date)->format('d-m-Y') }}</td><td>{{ $r->iss_no }}</td><td>{{ $r->serial_no }}</td><td class="num">{{ $n($r->qty) }}</td><td>{{ $r->remarks }}</td><td>{{ $r->raised_by_code }}</td>
                <td>{{ $r->stores_on ? \Illuminate\Support\Carbon::parse($r->stores_on)->format('d-m-Y').' '.$r->stores_by_code : '' }}</td>
                <td>@if (! $r->stores_on)@can('stores.issue')<button type="button" class="btn btn-sm btn-edit" wire:click="receive({{ $r->id }})" title="Receive"><i class="fa-solid fa-check"></i></button>@endcan @endif</td></tr>
            @empty<tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-boxes-packing"></i>None raised.</div></td></tr>@endforelse</tbody></table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

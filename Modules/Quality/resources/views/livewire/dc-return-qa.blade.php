@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['qa', 'stock'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @if ($open)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clipboard-check"></i>{{ $open->ret_no }} &middot; DC {{ $open->dc_no }} &middot; {{ $open->supplier_name }}</h2><button type="button" class="btn btn-outline btn-sm" wire:click="$set('returnId', null)">Close</button></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>QA date *</label><input type="date" class="form-control" wire:model="qaOn">@error('qaOn')<span class="error">{{ $message }}</span>@enderror @error('qa_on')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="grid-column:span 3"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="remarks"></div>
            </div>
            <div class="table-wrap"><table class="list"><thead><tr><th>Part number</th><th>Batch</th><th class="num">Received</th><th class="num">Accepted</th><th class="num">Scrap</th><th class="num">NRDC</th></tr></thead>
                <tbody>@foreach ($lines as $l)<tr wire:key="q{{ $l->id }}"><td class="strong">{{ $l->part_number }}</td><td>{{ $l->batch_no }}</td><td class="num">{{ $n($l->qty) }}</td>
                    @foreach (['acc', 'scrap', 'nrdc'] as $f)<td><input type="number" step="any" min="0" class="form-control" style="width:100px;margin-left:auto" wire:model="qty.{{ $l->id }}.{{ $f }}"></td>@endforeach</tr>@endforeach</tbody></table></div>
            @can('quality.dc-return')<div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save QA</button></div>@endcan
        </div>
    @endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-rotate-left"></i>Returnable DC returns ({{ number_format($rows->total()) }})</h2></div>
        <div class="table-wrap"><table class="list"><thead><tr><th>Return no</th><th>Date</th><th>DC no</th><th>Supplier</th><th>Supplier DC</th><th>LR</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($rows as $r)<tr wire:key="r{{ $r->id }}"><td class="strong">{{ $r->ret_no }}</td><td>{{ $date($r->ret_date) }}</td><td>{{ $r->dc_no }}</td><td>{{ $r->supplier_name }}</td><td>{{ $r->supplier_dc_no }}</td><td>{{ $r->line_rejection_no }}</td>
                <td><span class="badge {{ $r->qa_on ? 'badge-green' : 'badge-yellow' }}">{{ $r->qa_on ? 'Done '.$date($r->qa_on) : 'Awaiting QA' }}</span></td>
                <td>@if (! $r->qa_on)<button type="button" class="btn btn-sm btn-edit" wire:click="open({{ $r->id }})" title="Inspect"><i class="fa-solid fa-clipboard-check"></i></button>@endif</td></tr>
            @empty<tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-rotate-left"></i>No returns.</div></td></tr>@endforelse</tbody></table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

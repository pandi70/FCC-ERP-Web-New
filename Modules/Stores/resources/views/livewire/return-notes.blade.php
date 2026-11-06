@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0')
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['return', 'stock', 'lines'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @can('stores.issue')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-rotate-left"></i>New return note</h2></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Issue slip number *</label><input type="text" class="form-control" placeholder="e.g. IssQ2600002" wire:model.live.debounce.500ms="issueNo">@error('issueNo')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="grid-column:span 3"><label>Reason *</label><input type="text" class="form-control" maxlength="200" wire:model="reason">@error('reason')<span class="error">{{ $message }}</span>@enderror</div>
            </div>
            @if ($issue)
                <div class="table-wrap"><table class="list">
                    <thead><tr><th class="num">S.no</th><th>Part number</th><th class="num">Issued</th><th class="num">Returned</th><th class="num">Return now</th></tr></thead>
                    <tbody>@foreach ($lines as $l)<tr wire:key="r{{ $l->id }}"><td class="num">{{ $l->sno }}</td><td class="strong">{{ $l->part_number }}</td><td class="num">{{ $n($l->qty) }}</td><td class="num">{{ $n($l->qty_returned) }}</td>
                        <td><input type="number" step="any" min="0" class="form-control" style="width:100px;margin-left:auto" wire:model="qty.{{ $l->id }}">@error("lines.{$l->id}")<span class="error">{{ $message }}</span>@enderror</td></tr>@endforeach</tbody>
                </table></div>
                <div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Raise return note</button></div>
            @endif
        </div>
    @endcan
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Return notes ({{ number_format($rows->total()) }})</h2></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>Return note</th><th>Date</th><th>Issue slip</th><th>Serial no</th><th>Reason</th><th>Raised by</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="n{{ $r->id }}"><td class="strong">{{ $r->ret_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->ret_date)->format('d-m-Y') }}</td><td>{{ $r->issue_no }}</td><td>{{ $r->serial_no }}</td><td>{{ $r->reason }}</td><td>{{ $r->raised_by_code }}</td>
                    <td><span class="badge {{ $r->accepted ? 'badge-green' : 'badge-yellow' }}">{{ $r->accepted ? 'Accepted' : 'Awaiting Stores' }}</span></td>
                    <td>@if (! $r->accepted)@can('stores.issue')<button type="button" class="btn btn-sm btn-edit" wire:click="accept({{ $r->id }})" title="Accept"><i class="fa-solid fa-check"></i></button>@endcan @endif</td></tr>
            @empty
                <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-rotate-left"></i>No return notes.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

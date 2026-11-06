@php($n = fn ($v) => (float) $v == 0.0 ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'))
<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-ban"></i>Line Rejections ({{ number_format($rows->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="LR, part, assembly order" wire:model.live.debounce.400ms="search"></div>
            @can('quality.lr.raise')<a href="{{ route('quality.line-rejections.create') }}" class="btn btn-accent"><i class="fa-solid fa-plus"></i> New LR</a>@endcan
        </div>
    </div>
    <div class="table-wrap"><table class="list">
        <thead><tr><th>LR no</th><th>Date</th><th>From</th><th>Part number</th><th class="num">Qty</th><th>Supplier</th><th class="num">Rework</th><th class="num">Scrap</th><th class="num">NRDC</th><th class="num">Ret DC</th><th class="num">Use as is</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            <tr wire:key="r{{ $r->id }}"><td class="strong"><a href="{{ route('quality.line-rejections.show', $r->id) }}">{{ $r->lr_no }}</a></td><td>{{ \Illuminate\Support\Carbon::parse($r->lr_date)->format('d-m-Y') }}</td><td>{{ $r->source === 'A' ? $r->iss_no : 'Stock' }}</td><td>{{ $r->part_number }}</td><td class="num">{{ $n($r->qty) }}</td><td>{{ $r->supplier }}</td>
                <td class="num">{{ $n($r->qty_rework) }}</td><td class="num">{{ $n($r->qty_scrap) }}</td><td class="num">{{ $n($r->qty_nrdc) }}</td><td class="num">{{ $n($r->qty_dc_return) }}</td><td class="num">{{ $n($r->qty_use_as_is) }}</td>
                <td><span class="badge {{ $r->qa_on ? 'badge-green' : 'badge-yellow' }}">{{ $r->qa_on ? 'Decided' : 'Awaiting Quality' }}</span></td></tr>
        @empty
            <tr><td colspan="12"><div class="empty-state"><i class="fa-solid fa-ban"></i>No line rejections found.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="pager">{{ $rows->links() }}</div>
</div>

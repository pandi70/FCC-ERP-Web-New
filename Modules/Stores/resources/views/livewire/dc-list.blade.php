@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0')
<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-truck-arrow-right"></i>Delivery Challans ({{ number_format($rows->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="DC, supplier, PO, GRN" wire:model.live.debounce.400ms="search"></div>
            <select class="form-control" wire:model.live="type"><option value="">All types</option>@foreach ($types as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select>
            @can('stores.dc')<a href="{{ route('stores.dcs.create') }}" class="btn btn-accent"><i class="fa-solid fa-plus"></i> New DC</a>@endcan
        </div>
    </div>
    <div class="table-wrap"><table class="list">
        <thead><tr><th>DC no</th><th>Date</th><th>Type</th><th>Supplier</th><th>PO</th><th>GRN / LR</th><th class="num">Sent</th><th class="num">Back</th><th class="num">Value</th></tr></thead>
        <tbody>
        @forelse ($rows as $d)
            <tr wire:key="d{{ $d->id }}"><td class="strong"><a href="{{ route('stores.dcs.show', $d->id) }}">{{ $d->dc_no }}</a></td><td>{{ \Illuminate\Support\Carbon::parse($d->dc_date)->format('d-m-Y') }}</td><td>{{ $types[$d->dc_type] ?? $d->dc_type }}</td><td>{{ $d->supplier_name }}</td><td>{{ $d->po_no }}</td><td>{{ $d->grn_no ?: $d->line_rejection_no }}</td>
                <td class="num">{{ $n($d->sent) }}</td><td class="num">{{ $d->dc_type === 'non_returnable' ? '' : $n($d->back) }}</td><td class="num">{{ number_format((float) $d->taxable_value, 2) }}</td></tr>
        @empty
            <tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-truck-arrow-right"></i>No delivery challans found.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="pager">{{ $rows->links() }}</div>
</div>

<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-truck-ramp-box"></i>Goods Receipt Notes ({{ number_format($rows->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="GRN, PO, supplier, invoice, part number" wire:model.live.debounce.400ms="search"></div>
            <select class="form-control" wire:model.live="status"><option value="">All statuses</option>@foreach ($statuses as $c => $s)<option value="{{ $c }}">{{ $s }}</option>@endforeach</select>
            @can('stores.grn.create')<a href="{{ route('stores.grns.create') }}" class="btn btn-accent"><i class="fa-solid fa-plus"></i> New GRN</a>@endcan
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>GRN no</th><th>GRN date</th><th>PO no</th><th>Supplier</th><th>Invoice / DC</th><th class="num">Lines</th><th class="num">Value</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($rows as $g)
                <tr wire:key="g{{ $g->id }}">
                    <td class="strong"><a href="{{ route('stores.grns.show', $g) }}">{{ $g->grn_no }}</a></td>
                    <td>{{ $g->grn_date->format('d-m-Y') }}</td><td>{{ $g->po_no }}</td><td>{{ $g->supplier_name }}</td><td>{{ $g->invoice_no }}</td>
                    <td class="num">{{ $g->lines_count }}</td><td class="num">{{ number_format((float) $g->total_value, 2) }}</td>
                    <td><span @class(['badge', 'badge-yellow' => $g->status === 0, 'badge-blue' => $g->status === 1, 'badge-green' => $g->status === 2, 'badge-gray' => $g->status === 3])>{{ $g->statusLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-truck-ramp-box"></i>No GRNs found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pager">{{ $rows->links() }}</div>
</div>

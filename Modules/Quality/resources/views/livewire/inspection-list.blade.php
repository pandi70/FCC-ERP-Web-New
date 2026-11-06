<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-clipboard-check"></i>Goods Acceptance Note ({{ number_format($rows->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="GRN, PO, supplier, part, casting no" wire:model.live.debounce.400ms="search"></div>
            <select class="form-control" wire:model.live="show"><option value="pending">Awaiting QA</option><option value="quarantine">In quarantine</option><option value="all">All GRNs</option></select>
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>GRN no</th><th>GRN date</th><th>PO no</th><th>Supplier</th><th class="num">Lines</th><th>QA date</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $g)
                <tr wire:key="i{{ $g->id }}">
                    <td class="strong"><a href="{{ route('stores.grns.show', $g) }}">{{ $g->grn_no }}</a></td><td>{{ $g->grn_date->format('d-m-Y') }}</td><td>{{ $g->po_no }}</td><td>{{ $g->supplier_name }}</td>
                    <td class="num">{{ $g->lines_count }}</td><td>{{ $g->qa_date?->format('d-m-Y') }}</td>
                    <td><span @class(['badge', 'badge-yellow' => $g->status === 0, 'badge-blue' => $g->status === 1, 'badge-green' => $g->status === 2, 'badge-gray' => $g->status === 3])>{{ $g->statusLabel() }}</span></td>
                    <td>@can('quality.gan.manage')<a class="btn btn-sm btn-edit" href="{{ route('quality.inspections.edit', $g) }}" title="Inspect"><i class="fa-solid fa-clipboard-check"></i></a>@endcan</td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-clipboard-check"></i>Nothing here.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pager">{{ $rows->links() }}</div>
</div>

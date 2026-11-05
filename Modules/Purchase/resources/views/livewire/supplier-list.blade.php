<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-truck-field"></i>Suppliers ({{ number_format($suppliers->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Code, name, city, GST no">
            </div>
            <select class="form-control" wire:model.live="filter">
                <option value="all">All suppliers</option>
                <option value="approved">Approved and active</option>
                <option value="pending">Approval pending</option>
                <option value="inactive">Inactive / holiday / block list</option>
            </select>
            @can('purchase.suppliers.manage')
                <a href="{{ route('purchase.suppliers.create') }}" class="btn btn-accent btn-sm"><i class="fa-solid fa-plus"></i> New</a>
            @endcan
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Code</th><th>Name</th><th>City</th><th>GST no</th><th>Class</th><th class="num">Parts priced</th><th>Status</th><th class="num">Actions</th></tr></thead>
            <tbody>
            @forelse ($suppliers as $s)
                <tr wire:key="s-{{ $s->id }}">
                    <td class="strong">{{ $s->code }}</td>
                    <td>{{ $s->name }}</td>
                    <td>{{ $s->city }}</td>
                    <td>{{ $s->gst_no }}</td>
                    <td>{{ config('fcc_purchase.supplier_classes')[$s->classification] ?? $s->classification }}</td>
                    <td class="num">{{ number_format($s->prices_count) }}</td>
                    <td>
                        @if ($s->is_inactive || $s->status !== 'active')
                            <span class="badge badge-red">{{ $s->is_inactive ? 'Inactive' : config('fcc_purchase.supplier_statuses')[$s->status] }}</span>
                        @elseif ($s->is_approved)
                            <span class="badge badge-green">Approved</span>
                        @else
                            <span class="badge badge-yellow">Approval pending</span>
                        @endif
                    </td>
                    <td class="num"><a href="{{ route('purchase.suppliers.edit', $s) }}" class="btn btn-sm btn-edit" title="{{ Gate::allows('purchase.suppliers.manage') ? 'Modify' : 'View' }}">
                        <i class="fa-solid {{ Gate::allows('purchase.suppliers.manage') ? 'fa-pen-to-square' : 'fa-eye' }}"></i></a></td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-truck-field"></i>No suppliers found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($suppliers->hasPages())
        <div class="pager">{{ $suppliers->links('partials.pager') }}</div>
    @endif
</div>

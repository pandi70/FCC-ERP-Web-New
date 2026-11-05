<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-address-card"></i>Quote customers ({{ number_format($customers->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Customer code, name or location">
            </div>
            @can('sales.quote-customers.create')
                <a href="{{ route('sales.quote-customers.create') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> New</a>
            @endcan
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Code</th><th>Customer</th><th>Location</th><th>Type</th><th class="num">Contacts</th><th>Customer master</th><th>Status</th><th class="num">Actions</th></tr></thead>
            <tbody>
            @forelse ($customers as $c)
                <tr wire:key="qc-{{ $c->id }}">
                    <td class="strong">{{ $c->code }}</td>
                    <td>{{ $c->name }}</td>
                    <td>{{ $c->location }}</td>
                    <td>{{ $types[$c->customer_type_id] ?? '—' }}</td>
                    <td class="num">{{ $c->contacts_count }}</td>
                    <td>@if ($c->customer_id)<span class="badge badge-green">Registered</span>@else<span class="muted">—</span>@endif</td>
                    <td>@if ($c->is_active)<span class="badge badge-green">Active</span>@else<span class="badge badge-gray">Inactive</span>@endif</td>
                    <td class="num">
                        <a href="{{ route('sales.quote-customers.edit', $c) }}" class="btn btn-sm {{ Gate::allows('sales.quote-customers.update') ? 'btn-edit' : 'btn-outline' }}" title="Open">
                            <i class="fa-solid {{ Gate::allows('sales.quote-customers.update') ? 'fa-pen-to-square' : 'fa-eye' }}"></i>
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-address-card"></i>No quote customers found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($customers->hasPages())
        <div class="pager">{{ $customers->links('partials.pager') }}</div>
    @endif
</div>

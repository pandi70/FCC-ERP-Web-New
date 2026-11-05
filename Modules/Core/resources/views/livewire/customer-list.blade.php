<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-building"></i>Customers ({{ number_format($customers->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Search code, company, city or GST">
            </div>
            <select class="form-control" wire:model.live="status">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
                <option value="all">All</option>
            </select>
            @can('core.customers.create')
                <a href="{{ route('core.customers.create') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> New customer</a>
            @endcan
        </div>
    </div>

    <div class="table-wrap">
        <table class="list">
            <thead>
            <tr>
                <th>Code</th>
                <th>Company</th>
                <th>City</th>
                <th>Country</th>
                <th>GST</th>
                <th>Status</th>
                <th class="num">Actions</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($customers as $customer)
                <tr wire:key="customer-{{ $customer->id }}">
                    <td class="strong">{{ $customer->code }}</td>
                    <td>
                        <div class="strong">{{ $customer->company_name }}</div>
                        @if ($customer->category)
                            <small class="muted">{{ $customer->category }}</small>
                        @endif
                    </td>
                    <td>{{ $customer->city ?? '—' }}</td>
                    <td>{{ $customer->country ?? '—' }}</td>
                    <td>{{ $customer->gst ?? '—' }}</td>
                    <td>
                        @if ($customer->is_active)
                            <span class="badge badge-green">Active</span>
                        @else
                            <span class="badge badge-gray">Inactive</span>
                        @endif
                    </td>
                    <td class="num">
                        @can('core.customers.update')
                            <a href="{{ route('core.customers.edit', $customer) }}" class="btn btn-sm btn-edit" title="Edit"><i class="fa-solid fa-pen-to-square"></i></a>
                        @else
                            <a href="{{ route('core.customers.edit', $customer) }}" class="btn btn-sm btn-outline" title="View"><i class="fa-solid fa-eye"></i></a>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="empty-state"><i class="fa-solid fa-building"></i>No customers found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($customers->hasPages())
        <div class="pager">{{ $customers->links('partials.pager') }}</div>
    @endif
</div>

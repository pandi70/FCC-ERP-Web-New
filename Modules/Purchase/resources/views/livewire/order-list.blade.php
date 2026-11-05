@php
    $badge = ['requested' => ['badge-blue', 'Awaiting approval'], 'approved' => ['badge-green', 'Approved'], 'sent' => ['badge-green', 'Sent to supplier']];
@endphp
<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-file-invoice-dollar"></i>Purchase orders ({{ number_format($orders->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="PO no, supplier, quote ref, part number">
            </div>
            <select class="form-control" wire:model.live="state">
                <option value="open">Open POs</option>
                <option value="requested">Awaiting approval</option>
                <option value="approved">Approved, not sent</option>
                <option value="sent">Sent to supplier</option>
                <option value="amended">Amended (old versions)</option>
                <option value="all">All</option>
            </select>
            <select class="form-control" wire:model.live="type">
                <option value="">All PO types</option>
                @foreach (config('fcc_purchase.po_types') as $code => $t)<option value="{{ $code }}">{{ $t[0] }}</option>@endforeach
            </select>
            @can('purchase.orders.create')
                <a href="{{ route('purchase.orders.create') }}" class="btn btn-accent btn-sm"><i class="fa-solid fa-plus"></i> New PO</a>
            @endcan
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>PO no</th><th>PO date</th><th>Supplier</th><th>PO type</th><th>Quote ref</th><th class="num">Lines</th><th class="num">Value</th><th>Status</th><th class="num">Actions</th></tr></thead>
            <tbody>
            @forelse ($orders as $po)
                <tr wire:key="po-{{ $po->id }}">
                    <td class="strong"><a href="{{ route('purchase.orders.show', $po) }}">{{ $po->po_no }}</a></td>
                    <td>{{ $po->po_date->format('d-m-Y') }}</td>
                    <td>{{ $po->supplier->code }} &middot; {{ $po->supplier->name }}</td>
                    <td>{{ $po->typeLabel() }}</td>
                    <td>{{ $po->quote_ref }}</td>
                    <td class="num">{{ $po->lines_count }}</td>
                    <td class="num">{{ $currencies[$po->currency_id] ?? '' }} {{ \Modules\Sales\Support\Money::format($po->total_value) }}</td>
                    <td>
                        @if ($po->status !== 'open')
                            <span class="badge badge-gray">{{ ucfirst($po->status) }}</span>
                        @else
                            <span class="badge {{ $badge[$po->approval_status][0] }}">{{ $badge[$po->approval_status][1] }}</span>
                        @endif
                    </td>
                    <td class="num" style="white-space:nowrap">
                        <a href="{{ route('purchase.orders.show', $po) }}" class="btn btn-sm btn-outline" title="View"><i class="fa-solid fa-eye"></i></a>
                        @can('purchase.orders.create')
                            @if ($po->editable() || $po->amendable())
                                <a href="{{ route('purchase.orders.edit', $po) }}" class="btn btn-sm btn-edit" title="{{ $po->editable() ? 'Modify' : 'Amend' }}"><i class="fa-solid fa-pen-to-square"></i></a>
                            @endif
                        @endcan
                        <a href="{{ route('purchase.orders.print', $po) }}" target="_blank" class="btn btn-sm btn-outline" title="Print"><i class="fa-solid fa-print"></i></a>
                        <a href="{{ route('purchase.orders.pdf', $po) }}" class="btn btn-sm btn-outline" title="Download PDF"><i class="fa-solid fa-file-pdf"></i></a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-file-invoice-dollar"></i>No purchase orders found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($orders->hasPages())
        <div class="pager">{{ $orders->links('partials.pager') }}</div>
    @endif
</div>

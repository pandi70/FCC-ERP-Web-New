<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-file-signature"></i>Order acknowledgement ({{ number_format($orders->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="WO number, customer name, LOI / PO number">
            </div>
            <select class="form-control" wire:model.live="status">
                <option value="open">Open</option>
                <option value="cancelled">Cancelled</option>
                <option value="all">All</option>
            </select>
            @can('sales.oa.create')
                <a href="{{ route('sales.oa.create') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> New</a>
            @endcan
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>WO no</th><th>WO type</th><th>Issue</th><th>Customer</th><th>LOI no</th><th>Customer PO</th><th class="num">Valve / spare</th><th class="num">Value</th><th>Quote</th><th>Stage</th><th class="num">Actions</th></tr></thead>
            <tbody>
            @forelse ($orders as $wo)
                <tr wire:key="oa-{{ $wo->id }}" @style(['opacity:.6' => $wo->status === 'cancelled'])>
                    <td class="strong">{{ $wo->wo_no }}</td>
                    <td>{{ $woTypes[$wo->wo_type_id] ?? '—' }}</td>
                    <td>{{ $wo->issue_no }} / {{ $wo->issue_date->format('d-m-Y') }}</td>
                    <td>{{ $wo->customer->company_name }}</td>
                    <td>{{ $wo->loi_no }}</td>
                    <td>{{ $wo->customer_po_no }}<br><small class="muted">{{ $wo->customer_po_date->format('d-m-Y') }}</small></td>
                    <td class="num">{{ $wo->valve_qty }} / {{ $wo->spare_qty }}</td>
                    <td class="num">{{ $currencies[$wo->currency_id] ?? '' }} {{ \Modules\Sales\Support\Money::format($wo->total_value) }}</td>
                    <td>{{ $wo->quote?->quote_no ?? '—' }}</td>
                    <td><small>{{ $wo->stage() }}</small></td>
                    <td class="num" style="white-space:nowrap">
                        <a href="{{ route('sales.oa.edit', ['workOrder' => $wo, 'mode' => 'view']) }}" class="btn btn-sm btn-outline" title="View"><i class="fa-solid fa-eye"></i></a>
                        @can('sales.oa.update')
                            @if ($wo->status === 'open')
                                <a href="{{ route('sales.oa.edit', $wo) }}" class="btn btn-sm btn-edit" title="Modify"><i class="fa-solid fa-pen-to-square"></i></a>
                            @endif
                        @endcan
                        <a href="{{ route('sales.oa.print', $wo) }}" target="_blank" class="btn btn-sm btn-outline" title="Print OA"><i class="fa-solid fa-print"></i></a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="11"><div class="empty-state"><i class="fa-solid fa-file-signature"></i>No work orders found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($orders->hasPages())
        <div class="pager">{{ $orders->links('partials.pager') }}</div>
    @endif
</div>

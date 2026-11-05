<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-clipboard-list"></i>Work orders ({{ number_format($orders->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="WO number, customer, LOI / PO number, project">
            </div>
            <select class="form-control" wire:model.live="stage">
                <option value="all">All stages</option>
                <option value="no_cr">OA done, CR not started</option>
                <option value="draft">CR draft</option>
                <option value="completed">CR complete (awaiting approval)</option>
                <option value="approved">CR approved</option>
            </select>
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>WO no</th><th>WO date</th><th>Customer</th><th>Customer PO</th><th class="num">Valve / spare</th><th class="num">Serial nos</th><th class="num">Value</th><th>Stage</th><th class="num">Actions</th></tr></thead>
            <tbody>
            @forelse ($orders as $wo)
                @php($cr = $wo->contractReview)
                @php($badge = match (true) { ! $cr || $cr->stage === 'new' => 'badge-gray', $cr->stage === 'approved' => 'badge-green', $cr->stage === 'completed' => 'badge-blue', $cr->rework => 'badge-red', default => 'badge-yellow' })
                <tr wire:key="wo-{{ $wo->id }}">
                    <td class="strong">{{ $wo->wo_no }}</td>
                    <td>{{ $wo->wo_date->format('d-m-Y') }}</td>
                    <td>{{ $wo->customer->company_name }}</td>
                    <td>{{ $wo->customer_po_no }}</td>
                    <td class="num">{{ $wo->valve_qty }} / {{ $wo->spare_qty }}</td>
                    <td class="num">{{ $wo->lines->count() }}</td>
                    <td class="num">{{ $currencies[$wo->currency_id] ?? '' }} {{ \Modules\Sales\Support\Money::format($wo->total_value) }}</td>
                    <td><span class="badge {{ $badge }}">{{ $wo->stage() }}</span></td>
                    <td class="num" style="white-space:nowrap">
                        @can('sales.oa.view')
                            <a href="{{ route('sales.oa.edit', ['workOrder' => $wo, 'mode' => 'view']) }}" class="btn btn-sm btn-outline" title="Order acknowledgement"><i class="fa-solid fa-file-signature"></i></a>
                        @endcan
                        @can('sales.croe.view')
                            <a href="{{ route('sales.croe.show', ['workOrder' => $wo, 'mode' => 'view']) }}" class="btn btn-sm btn-edit" title="Contract review"><i class="fa-solid fa-file-contract"></i></a>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-clipboard-list"></i>No work orders found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($orders->hasPages())
        <div class="pager">{{ $orders->links('partials.pager') }}</div>
    @endif
</div>

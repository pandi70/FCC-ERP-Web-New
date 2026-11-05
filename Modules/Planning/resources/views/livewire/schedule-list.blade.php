@php
    $statusBadge = ['draft' => ['badge-yellow', 'Draft'], 'saved' => ['badge-blue', 'Saved - awaiting release'], 'released' => ['badge-green', 'Released for manufacturing']];
@endphp
<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-calendar-days"></i>Manufacturing schedule ({{ number_format($orders->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="WO number, customer, LOI / PO number, project">
            </div>
            <select class="form-control" wire:model.live="mode">
                <option value="new">New: CR released, not planned</option>
                <option value="draft">Draft</option>
                <option value="saved">Saved, awaiting release</option>
                <option value="released">Released for manufacturing</option>
                <option value="all">All</option>
            </select>
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>WO no</th><th>Customer</th><th>Customer PO</th><th>PO receipt</th><th>CR released</th><th class="num">Serial nos</th><th>Schedule</th><th class="num">Actions</th></tr></thead>
            <tbody>
            @forelse ($orders as $wo)
                <tr wire:key="wo-{{ $wo->id }}">
                    <td class="strong">{{ $wo->wo_no }}</td>
                    <td>{{ $wo->customer->company_name }}</td>
                    <td>{{ $wo->customer_po_no }}</td>
                    <td>{{ $wo->po_receipt_date?->format('d-m-Y') }}</td>
                    <td>
                        @if ($wo->contractReview?->stage === 'approved')
                            Issue {{ $wo->contractReview->issue_no }} &middot; {{ $wo->contractReview->approved_at?->format('d-m-Y') }}
                        @else
                            <span class="badge badge-yellow">CR {{ $wo->contractReview?->stage ?? 'not started' }}</span>
                        @endif
                    </td>
                    <td class="num">{{ $wo->lines->count() }}</td>
                    <td>
                        @if ($wo->schedule_status)
                            <span class="badge {{ $statusBadge[$wo->schedule_status][0] }}">{{ $statusBadge[$wo->schedule_status][1] }}</span>
                            @if ($wo->schedule_issue) <span class="muted">issue {{ $wo->schedule_issue }}</span> @endif
                        @else
                            <span class="badge badge-gray">Not planned</span>
                        @endif
                    </td>
                    <td class="num" style="white-space:nowrap">
                        <a href="{{ route('planning.schedules.show', $wo) }}" class="btn btn-sm btn-edit" title="Manufacturing schedule">
                            <i class="fa-solid {{ $wo->schedule_status ? 'fa-calendar-days' : 'fa-play' }}"></i> {{ $wo->schedule_status ? 'Open' : 'Proceed for planning' }}
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-calendar-days"></i>
                    {{ $mode === 'new' ? 'No work orders waiting for planning. A work order appears here once its contract review is approved.' : 'No work orders found.' }}
                </div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($orders->hasPages())
        <div class="pager">{{ $orders->links('partials.pager') }}</div>
    @endif
</div>

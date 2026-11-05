<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-file-invoice"></i>Quote register ({{ number_format($quotes->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Quote no, customer / end user, project, enquiry ref">
            </div>
            <select class="form-control" wire:model.live="show">
                <option value="all">All quotes</option>
                <option value="draft">Drafts only</option>
                <option value="live">Saved quotes only</option>
            </select>
            @can('sales.quotes.create')
                <a href="{{ route('sales.quotes.create') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> New</a>
            @endcan
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead>
            <tr><th>Quote no</th><th>Customer</th><th>End user</th><th>Project</th><th>Enquiry ref</th><th>Receipt</th><th>Due</th><th class="num">Value</th><th>Status</th><th>WO</th><th class="num">Actions</th></tr>
            </thead>
            <tbody>
            @forelse ($quotes as $quote)
                @php($canModify = Gate::allows('sales.quotes.update'))
                <tr wire:key="quote-{{ $quote->id }}" @style(['background:#fef2f2' => $quote->is_draft])>
                    <td class="strong" @style(['color:#b91c1c' => $quote->is_draft])>{{ $quote->displayNo() }}</td>
                    <td>{{ $quote->customer?->name ?? '—' }}</td>
                    <td>{{ $quote->end_user_tba ? 'TBA' : ($quote->endUser?->name ?? '—') }}</td>
                    <td>{{ $quote->project ?? '—' }}</td>
                    <td>{{ $quote->customer_enquiry_ref ?? '—' }}</td>
                    <td>{{ $quote->enquiry_receipt_date?->format('d-m-Y') ?? '—' }}</td>
                    <td>
                        {{ $quote->due_date?->format('d-m-Y') ?? '—' }}
                        @if (! $quote->submission_date && $quote->computeDaysOverdue() > 0)<span class="badge badge-red">{{ $quote->computeDaysOverdue() }}d late</span>@endif
                    </td>
                    <td class="num">{{ $currencies[$quote->currency_id] ?? '' }} {{ \Modules\Sales\Support\Money::format($quote->total_value) }}</td>
                    <td>@if ($quote->is_draft)<span class="badge badge-red">Draft</span>@else{{ $statuses[$quote->enquiry_status_id] ?? '—' }}@endif</td>
                    <td>{{ $quote->workOrder?->wo_no ?? '—' }}</td>
                    <td class="num" style="white-space:nowrap">
                        <a href="{{ route('sales.quotes.edit', ['quote' => $quote, 'mode' => 'view']) }}" class="btn btn-sm btn-outline" title="View"><i class="fa-solid fa-eye"></i></a>
                        @if ($canModify)
                            <a href="{{ route('sales.quotes.edit', $quote) }}" class="btn btn-sm btn-edit" title="Modify"><i class="fa-solid fa-pen-to-square"></i></a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="11"><div class="empty-state"><i class="fa-solid fa-file-invoice"></i>No quotes found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($quotes->hasPages())
        <div class="pager">{{ $quotes->links('partials.pager') }}</div>
    @endif
</div>

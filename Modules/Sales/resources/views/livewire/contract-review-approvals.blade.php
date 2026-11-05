<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-stamp"></i>Contract review approval</h2>
        <div class="toolbar">
            <button type="button" class="btn btn-sm {{ $show === 'pending' ? 'btn-primary' : 'btn-outline' }}" wire:click="$set('show', 'pending')">Awaiting approval</button>
            <button type="button" class="btn btn-sm {{ $show === 'approved' ? 'btn-primary' : 'btn-outline' }}" wire:click="$set('show', 'approved')">Approved</button>
        </div>
    </div>
    @if ($show === 'pending')
        <div class="card-body" style="padding:8px 16px"><span class="muted"><span class="badge badge-red">Red</span> = approval due within 1 day.</span></div>
    @endif
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>WO no</th><th>Customer</th><th>Issue</th><th>Description of change</th><th>Completed by</th><th>{{ $show === 'pending' ? 'Approval due' : 'Approved' }}</th><th class="num">Actions</th></tr></thead>
            <tbody>
            @forelse ($reviews as $cr)
                @php($due = $cr->approvalDue())
                @php($urgent = $show === 'pending' && $due && $due->lte(now()->addDay()))
                <tr wire:key="appr-{{ $cr->id }}" @style(['background:#fef2f2' => $urgent])>
                    <td class="strong">{{ $cr->workOrder->wo_no }}</td>
                    <td>{{ $cr->workOrder->customer->company_name }}</td>
                    <td>{{ $show === 'pending' ? $cr->nextIssueNo() : $cr->issue_no }}</td>
                    <td>{{ $cr->completion_remarks }}</td>
                    <td>{{ $cr->completedBy?->name }} <small class="muted">{{ $cr->completed_at?->format('d-m-Y') }}</small></td>
                    <td>@if ($show === 'pending'){{ $due?->format('d-m-Y') }}@else{{ $cr->approved_at?->format('d-m-Y') }} <small class="muted">{{ $cr->approvedBy?->name }}</small>@endif</td>
                    <td class="num">
                        <a href="{{ route('sales.croe.show', $cr->workOrder) }}" class="btn btn-sm {{ $show === 'pending' ? 'btn-accent' : 'btn-outline' }}">
                            <i class="fa-solid {{ $show === 'pending' ? 'fa-stamp' : 'fa-eye' }}"></i> {{ $show === 'pending' ? 'Review & approve' : 'View' }}
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="empty-state"><i class="fa-solid fa-stamp"></i>Nothing here.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($reviews->hasPages())
        <div class="pager">{{ $reviews->links('partials.pager') }}</div>
    @endif
</div>

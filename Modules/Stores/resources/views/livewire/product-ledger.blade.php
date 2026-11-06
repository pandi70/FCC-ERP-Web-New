@php($qty = fn ($v) => (float) $v == 0.0 ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'))
<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-book"></i>Product Ledger ({{ number_format($rows->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Part number" wire:model.live.debounce.400ms="part"></div>
            <input type="date" class="form-control" title="From date" wire:model.live="from"><input type="date" class="form-control" title="To date" wire:model.live="to">
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Date</th><th>Part number</th><th>Type</th><th>Document</th><th class="num">Receipts</th><th class="num">Issues</th><th class="num">Balance</th><th class="num">Unit value</th><th>Remarks</th><th>By</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="m{{ $r->id }}">
                    <td>{{ \Illuminate\Support\Carbon::parse($r->moved_on)->format('d-m-Y') }}</td><td class="strong">{{ $r->part_number }}</td><td>{{ $types[$r->type] ?? $r->type }}</td><td>{{ $r->doc_no }}</td>
                    <td class="num">{{ $qty($r->qty_in) }}</td><td class="num">{{ $qty($r->qty_out) }}</td><td class="num">{{ $qty($r->balance) ?: '0' }}</td><td class="num">{{ number_format((float) $r->unit_value, 2) }}</td><td>{{ $r->remarks }}</td><td>{{ $r->created_by_code }}</td>
                </tr>
            @empty
                <tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-book"></i>No movements found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pager">{{ $rows->links() }}</div>
</div>

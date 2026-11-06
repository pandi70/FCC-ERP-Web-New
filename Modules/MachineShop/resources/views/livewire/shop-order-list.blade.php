@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    $status = function ($o) {
        if ($o->cancel_by_code) { return ['Cancelled', 'badge-gray']; }
        if ($o->prod_cancel_by_code) { return ['Cancel: Stores to take back', 'badge-red']; }
        if ((float) $o->acc_qty + (float) $o->rej_qty >= (float) $o->qty) { return ['Produced', 'badge-green']; }
        if ($o->issued) { return ['In production', 'badge-blue']; }
        return [[0 => 'Waiting for Production', 1 => 'With Engineering', 2 => 'Waiting for Stores'][$o->prod_status] ?? '', 'badge-yellow'];
    };
@endphp
<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-gears"></i>Shop Orders ({{ number_format($rows->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Order, part, serial" wire:model.live.debounce.400ms="search"></div>
            @can('machineshop.order')<a href="{{ route('machineshop.orders.create') }}" class="btn btn-accent"><i class="fa-solid fa-plus"></i> New Shop Order</a>@endcan
        </div>
    </div>
    <div class="table-wrap"><table class="list">
        <thead><tr><th>Order no</th><th>Date</th><th>Part number</th><th>Description</th><th>Serial no</th><th class="num">Qty</th><th class="num">Accepted</th><th class="num">Rejected</th><th>Expected</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($rows as $o)
            @php([$label, $badge] = $status($o))
            <tr wire:key="o{{ $o->id }}"><td class="strong"><a href="{{ route('machineshop.orders.show', $o->id) }}">{{ $o->order_no }}</a></td><td>{{ $date($o->order_date) }}</td><td>{{ $o->part_number }}</td><td>{{ \Illuminate\Support\Str::limit(str_replace(["\r", "\n"], ' ', (string) $o->description), 40) }}</td><td>{{ $o->serial_no }}</td>
                <td class="num">{{ $n($o->qty) }}</td><td class="num">{{ $n($o->acc_qty) }}</td><td class="num">{{ $n($o->rej_qty) }}</td><td>{{ $date($o->exp_date) }}</td><td><span class="badge {{ $badge }}">{{ $label }}</span></td></tr>
        @empty
            <tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-gears"></i>No shop orders found.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="pager">{{ $rows->links() }}</div>
</div>

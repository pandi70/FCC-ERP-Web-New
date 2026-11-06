@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
@endphp
<div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-gears"></i>Shop order requests ({{ $requests->count() }})</h2>
            @can('purchase.orders.create')<a href="{{ route('purchase.orders.create', ['type' => 2]) }}" class="btn btn-accent"><i class="fa-solid fa-plus"></i> New sub-contract PO</a>@endcan</div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>Shop order</th><th>Part number</th><th>Description</th><th>From operation</th><th>To operation</th><th class="num">Requested</th><th class="num">On PO</th><th>Required by</th><th></th></tr></thead>
            <tbody>
            @forelse ($requests as $r)
                <tr wire:key="r{{ $r->order_no }}"><td class="strong">{{ $r->order_no }}</td><td>{{ $r->part_number }}</td><td>{{ \Illuminate\Support\Str::limit(str_replace(["\r", "\n"], ' ', (string) $r->description), 40) }}</td><td>{{ $r->from_op }}</td><td>{{ $r->to_op }}</td><td class="num">{{ $n($r->sc_qty) }}</td><td class="num">{{ $n($r->sc_po_qty) }}</td><td>{{ $date($r->sc_req_date) }}</td>
                    <td>@can('purchase.orders.create')<a href="{{ route('purchase.orders.create', ['shop_order' => $r->order_no]) }}" class="btn btn-sm btn-edit" title="Raise PO"><i class="fa-solid fa-file-circle-plus"></i></a>@endcan</td></tr>
            @empty
                <tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-gears"></i>No shop order is waiting for a sub-contract PO.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-truck-arrow-right"></i>Open sub-contract POs: material ({{ number_format($rows->total()) }})</h2></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>PO</th><th>Date</th><th>Supplier</th><th>Shop order</th><th>Part made</th><th>Material sent</th><th class="num">Needed</th><th class="num">At supplier</th><th class="num">Returned</th><th class="num">Still to send</th></tr></thead>
            <tbody>
            @forelse ($rows as $m)
                <tr><td class="strong"><a href="{{ route('purchase.orders.show', $m->id) }}">{{ $m->po_no }}</a></td><td>{{ $date($m->po_date) }}</td><td>{{ $m->supplier }}</td><td>{{ $m->shop_order_no }}</td><td>{{ $m->output_part }}</td><td>{{ $m->input_part }}</td><td class="num">{{ $n($m->qty) }}</td><td class="num">{{ $n($m->sent_qty) }}</td><td class="num">{{ $n($m->returned_qty) }}</td><td class="num">{{ $n(max(0, (float) $m->qty - (float) $m->sent_qty)) }}</td></tr>
            @empty
                <tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-truck-arrow-right"></i>No open sub-contract POs.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

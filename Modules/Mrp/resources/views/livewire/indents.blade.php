@php($qty = fn ($v) => (float) $v == 0.0 ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'))
<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-cart-plus"></i>Indents ({{ number_format($rows->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Part, description, last supplier" wire:model.live.debounce.400ms="search"></div>
            <button type="button" class="btn btn-outline" wire:click="export"><i class="fa-solid fa-file-excel" style="color:#1b7f3b"></i> Excel</button>
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Part number</th><th>Description</th><th>Unit</th><th>Type</th><th class="num">Demand</th><th class="num">Stock</th><th class="num">Under insp.</th><th class="num">Ordered</th><th class="num">Indent qty</th><th>Need by</th><th class="num">Lead days</th><th>Last supplier</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="i{{ $r->id }}">
                    <td class="strong">{{ $r->part_number }}</td><td>{{ \Illuminate\Support\Str::limit(str_replace(["\r", "\n"], ' ', (string) $r->description), 50) }}</td><td>{{ $r->uom }}</td><td>{{ $r->part_type }}</td>
                    <td class="num">{{ $qty($r->demand) }}</td><td class="num">{{ $qty($r->stock) }}</td><td class="num">{{ $qty($r->inspection_qty) }}</td><td class="num">{{ $qty($r->ordered_qty) }}</td><td class="num strong">{{ $qty($r->qty) }}</td>
                    <td>{{ $r->need_by ? \Illuminate\Support\Carbon::parse($r->need_by)->format('d-m-Y') : '' }}</td><td class="num">{{ $r->lead_days ?: '' }}</td><td>{{ $r->last_supplier }}</td>
                </tr>
            @empty
                <tr><td colspan="12"><div class="empty-state"><i class="fa-solid fa-cart-plus"></i>Nothing to indent.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pager">{{ $rows->links() }}</div>
</div>

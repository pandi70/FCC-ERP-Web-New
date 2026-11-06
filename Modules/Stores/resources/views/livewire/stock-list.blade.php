@php($qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0')
<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-boxes-stacked"></i>Stock ({{ number_format($rows->total()) }} parts, value {{ number_format((float) $total, 2) }})</h2>
        <div class="toolbar">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Part number or description" wire:model.live.debounce.400ms="search"></div>
            <label class="form-check" style="margin:0"><input type="checkbox" wire:model.live="all"> <span>Show zero stock</span></label>
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Part number</th><th>Description</th><th>Unit</th><th class="num">Stock on hand</th><th class="num">Of which imported</th><th class="num">Unit value</th><th class="num">Stock value</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="s{{ $r->id }}">
                    <td class="strong">{{ $r->part_number }}</td><td class="wrap">{{ \Illuminate\Support\Str::limit((string) $r->description, 70) }}</td><td>{{ $r->uom }}</td>
                    <td class="num">{{ $qty($r->on_hand) }}</td><td class="num">{{ (float) $r->import_qty ? $qty($r->import_qty) : '' }}</td><td class="num">{{ number_format((float) $r->unit_value, 2) }}</td>
                    <td class="num">{{ number_format((float) $r->on_hand * (float) $r->unit_value, 2) }}</td>
                    <td><a class="btn btn-sm btn-outline" title="Product ledger" href="{{ route('stores.ledger', ['part' => $r->part_number]) }}"><i class="fa-solid fa-book"></i></a></td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-boxes-stacked"></i>No stock found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pager">{{ $rows->links() }}</div>
</div>

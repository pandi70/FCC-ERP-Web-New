@php($qty = fn ($v) => (float) $v == 0.0 ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'))
<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-triangle-exclamation"></i>Shortages ({{ number_format($rows->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Part, serial, WO, description" wire:model.live.debounce.400ms="search"></div>
            <select class="form-control" wire:model.live="show"><option value="short">All shortages</option><option value="order">Only to order</option><option value="all">All requirements</option></select>
            <button type="button" class="btn btn-outline" wire:click="export"><i class="fa-solid fa-file-excel" style="color:#1b7f3b"></i> Excel</button>
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Plan date</th><th>WO no</th><th>Serial no</th><th>Part number</th><th>Description</th><th>Type</th><th class="num">Required</th><th class="num">Allocated</th><th class="num">Shortage</th><th class="num">Under insp.</th><th class="num">Ordered</th><th class="num">To order</th><th>Cover</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="s{{ $r->id }}">
                    <td>{{ $r->plan_date ? \Illuminate\Support\Carbon::parse($r->plan_date)->format('d-m-Y') : '' }}</td><td>{{ $r->wo_no }}</td><td>{{ $r->serial_no }}</td><td class="strong" style="padding-left:{{ 12 + 12 * $r->level }}px">{{ $r->part_number }}</td>
                    <td>{{ \Illuminate\Support\Str::limit(str_replace(["\r", "\n"], ' ', (string) $r->description), 50) }}</td><td>{{ $r->part_type }}</td>
                    <td class="num">{{ $qty($r->required) }}</td><td class="num">{{ $qty($r->allocated) }}</td><td class="num">{{ $qty($r->shortage) }}</td><td class="num">{{ $qty($r->inspection_qty) }}</td><td class="num">{{ $qty($r->ordered_qty) }}</td><td class="num strong">{{ $qty($r->to_order) }}</td><td>{{ $r->references }}</td>
                </tr>
            @empty
                <tr><td colspan="13"><div class="empty-state"><i class="fa-solid fa-triangle-exclamation"></i>No shortages found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pager">{{ $rows->links() }}</div>
</div>

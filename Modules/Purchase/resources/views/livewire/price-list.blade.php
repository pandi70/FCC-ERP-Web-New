<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-tags"></i>Supplier price &amp; leadtime ({{ number_format($prices->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Part number, supplier">
            </div>
            @can('purchase.suppliers.manage')
                <a href="{{ route('purchase.prices.create') }}" class="btn btn-accent btn-sm"><i class="fa-solid fa-plus"></i> New</a>
            @endcan
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Part number</th><th>Description</th><th>Supplier</th><th class="num">Unit price</th><th class="num">Lead time (days)</th><th>Effective from</th><th>Valid till</th><th class="num">Actions</th></tr></thead>
            <tbody>
            @forelse ($prices as $p)
                <tr wire:key="p-{{ $p->id }}">
                    <td class="strong">{{ $p->part_number }}</td>
                    <td>{{ \Illuminate\Support\Str::limit((string) ($descriptions[$p->part_number] ?? ''), 60) }}</td>
                    <td>{{ $p->supplier->code }} &middot; {{ $p->supplier->name }}</td>
                    <td class="num">{{ $currencies[$p->currency_id] ?? '' }} {{ number_format((float) $p->unit_price, 2) }}</td>
                    <td class="num">{{ $p->lead_time_days }}</td>
                    <td>{{ $p->effective_from?->format('d-m-Y') }}</td>
                    <td @style(['color:#b91c1c' => $p->valid_till && $p->valid_till->isPast()])>{{ $p->valid_till?->format('d-m-Y') }}</td>
                    <td class="num">@can('purchase.suppliers.manage')<a href="{{ route('purchase.prices.edit', $p) }}" class="btn btn-sm btn-edit" title="Modify"><i class="fa-solid fa-pen-to-square"></i></a>@endcan</td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-tags"></i>No supplier prices found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($prices->hasPages())
        <div class="pager">{{ $prices->links('partials.pager') }}</div>
    @endif
</div>

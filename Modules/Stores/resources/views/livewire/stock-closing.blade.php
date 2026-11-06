<div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-calendar-check"></i>Store Stock Closing</h2></div>
        <div class="card-body">
            @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
            @error('close')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
            <p style="margin-bottom:12px">Open month: <strong>{{ $open->format('F Y') }}</strong>. All stock documents must be dated in this month.</p>
            <table class="list" style="max-width:560px;margin-bottom:14px">
                <tr><td>GRNs in the month</td><td class="num">{{ number_format($grns) }}</td></tr>
                <tr><td>GRNs still awaiting QA (all months)</td><td class="num">{{ number_format($awaiting) }}</td></tr>
                <tr><td>Stock movements in the month</td><td class="num">{{ number_format((int) $moves->n) }}</td></tr>
                <tr><td>Quantity received / issued</td><td class="num">{{ number_format((float) $moves->qin, 3) }} / {{ number_format((float) $moves->qout, 3) }}</td></tr>
                <tr><td>Goods on DC past 180 days (must be cleared)</td><td class="num">{{ number_format($overdue->count()) }}</td></tr>
                <tr><td>Balances the ledger does not prove (must be zero)</td><td class="num">{{ number_format($unproved->count()) }}</td></tr>
            </table>
            @if (! $over)<p class="muted" style="margin-bottom:12px">{{ $open->format('F Y') }} is not over yet.</p>@endif
            <button type="button" class="btn btn-primary" wire:click="close" wire:confirm="Close {{ $open->format('F Y') }}? Documents can no longer be dated in this month." @disabled(! $over || $overdue->isNotEmpty() || $unproved->isNotEmpty())><i class="fa-solid fa-lock"></i> Close {{ $open->format('F Y') }}</button>
        </div>
    </div>

    @if ($overdue->isNotEmpty())
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-truck-arrow-right"></i>Goods on DC past 180 days ({{ $overdue->count() }})</h2></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>DC</th><th>Date</th><th>Type</th><th>Supplier</th><th>PO</th><th>Part number</th><th class="num">Sent</th><th class="num">Pending</th></tr></thead>
                <tbody>@foreach ($overdue as $d)
                    <tr><td class="strong">{{ $d->dc_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($d->dc_date)->format('d-m-Y') }}</td><td>{{ ucfirst($d->dc_type) }}</td><td>{{ $d->supplier_name }}</td><td>{{ $d->po_no }}</td><td>{{ $d->part_number }}</td><td class="num">{{ (float) $d->qty }}</td><td class="num">{{ $d->pending }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </div>
    @endif

    @if ($unproved->isNotEmpty())
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-scale-unbalanced"></i>Balances the ledger does not prove ({{ $unproved->count() }})</h2></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Part number</th><th class="num">On hand</th><th class="num">Ledger</th></tr></thead>
                <tbody>@foreach ($unproved->take(100) as $u)<tr><td class="strong">{{ $u->part_number }}</td><td class="num">{{ $u->on_hand }}</td><td class="num">{{ $u->ledger }}</td></tr>@endforeach</tbody>
            </table></div>
        </div>
    @endif

    @if ($closings->isNotEmpty())
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i>Closed months</h2></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Month</th><th>Stock closed</th><th class="num">Parts</th><th class="num">Non moving</th><th>Value closed</th><th class="num">Closing value</th></tr></thead>
                <tbody>@foreach ($closings as $c)
                    <tr><td class="strong">{{ \Illuminate\Support\Carbon::parse($c->month)->format('M Y') }}</td><td>{{ $c->stock_closed_at ? \Illuminate\Support\Carbon::parse($c->stock_closed_at)->format('d-m-Y H:i') : '' }}</td><td class="num">{{ number_format($c->parts) }}</td><td class="num">{{ number_format($c->non_moving_parts) }}</td>
                        <td>{{ $c->value_closed_at ? \Illuminate\Support\Carbon::parse($c->value_closed_at)->format('d-m-Y H:i') : 'Not yet' }}</td><td class="num">{{ $c->value_closed_at ? \Modules\Sales\Support\Money::format((string) $c->closing_value) : '' }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </div>
    @endif
</div>

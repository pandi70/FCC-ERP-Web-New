@php
    $last = $runs->first();
    $qty = fn ($v) => number_format((float) $v, 0);
@endphp
<div>
    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-gears"></i>MRP Run</h2>
            @can('mrp.run')<button type="button" class="btn btn-primary" wire:click="runNow" wire:loading.attr="disabled"><i class="fa-solid fa-play"></i> <span wire:loading.remove wire:target="runNow">Run now</span><span wire:loading wire:target="runNow">Running…</span></button>@endcan
        </div>
        <div class="card-body">
            @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
            @if ($last)
                <p style="margin-bottom:12px">Last run: <strong>{{ \Illuminate\Support\Carbon::parse($last->finished_at ?? $last->started_at)->format('d-m-Y H:i') }}</strong> by {{ $last->run_by }}. It also runs by itself every night at 02:00.</p>
                <div class="stats-row">
                    @foreach ([['dsc-blue', $last->serials, 'Serials planned', 'fa-barcode'], ['dsc-orange', $sums->rows_short, 'Shortage lines', 'fa-triangle-exclamation'], ['dsc-purple', $last->indent_parts, 'Parts to indent', 'fa-cart-plus'], ['dsc-green', $sums->allocated, 'Qty allocated from stock', 'fa-boxes-stacked']] as [$class, $value, $label, $icon])
                        <div class="dash-stat-card {{ $class }}"><div><div class="dsc-num">{{ $qty($value) }}</div><div class="dsc-label">{{ $label }}</div></div><div class="dsc-icon"><i class="fa-solid {{ $icon }}"></i></div></div>
                    @endforeach
                </div>
                <p class="muted">Shortage quantity is covered by {{ $qty($sums->inspection) }} under inspection and {{ $qty($sums->ordered) }} on order; {{ $qty($sums->to_order) }} is still to be ordered.</p>
            @else
                <div class="empty-state"><i class="fa-solid fa-gears"></i>MRP has not run yet.</div>
            @endif
        </div>
    </div>
    @if ($runs->isNotEmpty())
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i>Recent runs</h2></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Finished</th><th>Run by</th><th class="num">Serials</th><th class="num">Result rows</th><th class="num">Parts to indent</th><th class="num">Qty to indent</th></tr></thead>
                <tbody>@foreach ($runs as $r)<tr><td>{{ $r->finished_at ? \Illuminate\Support\Carbon::parse($r->finished_at)->format('d-m-Y H:i') : 'Did not finish' }}</td><td>{{ $r->run_by }}</td><td class="num">{{ $r->serials }}</td><td class="num">{{ number_format($r->shortage_rows) }}</td><td class="num">{{ number_format($r->indent_parts) }}</td><td class="num">{{ $qty($r->to_order_qty) }}</td></tr>@endforeach</tbody>
            </table></div>
        </div>
    @endif
</div>

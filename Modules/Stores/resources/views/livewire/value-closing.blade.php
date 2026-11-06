<div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-coins"></i>Monthly Value Closing</h2></div>
        <div class="card-body">
            @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
            @foreach (['value'] as $field)
                @error($field)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
            @endforeach
            @if ($closed === null)
                <p>No month has been closed yet. Close the stock first under <a href="{{ route('stores.closing') }}">Store Stock Closing</a>.</p>
            @else
                <p style="margin-bottom:12px">Month: <strong>{{ $month->format('F Y') }}</strong>. Rate = (opening stock x last rate + value received) / (opening stock + quantity received). It can be run again until the next month is closed.</p>
                <table class="list" style="max-width:560px;margin-bottom:14px">
                    <tr><td>Parts in the month</td><td class="num">{{ number_format($closed->parts) }}</td></tr>
                    <tr><td>Receipts waiting for a value (must be zero)</td><td class="num">{{ number_format($unvalued->count()) }}</td></tr>
                    <tr><td>GRNs without bill pass (valued at GRN price)</td><td class="num">{{ number_format($billPending) }}</td></tr>
                    @if ($closed->value_closed_at)
                        <tr><td>Closing value</td><td class="num">{{ \Modules\Sales\Support\Money::format((string) $closed->closing_value) }}</td></tr>
                        <tr><td>Parts in stock with no rate</td><td class="num">{{ number_format($unpriced) }}</td></tr>
                    @endif
                </table>
                <button type="button" class="btn btn-primary" wire:click="close" wire:confirm="Set the weighted average cost of {{ $month->format('F Y') }}?" @disabled($unvalued->isNotEmpty())><i class="fa-solid fa-coins"></i> {{ $closed->value_closed_at ? 'Run again' : 'Close value' }}</button>
            @endif
        </div>
    </div>

    @if ($unvalued->isNotEmpty())
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-pen-to-square"></i>Receipts waiting for a value ({{ $unvalued->count() }})</h2></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Date</th><th>Type</th><th>Document</th><th>Part number</th><th class="num">Qty</th><th>Unit value</th><th></th></tr></thead>
                <tbody>@foreach ($unvalued as $m)
                    <tr wire:key="uv-{{ $m->id }}"><td>{{ \Illuminate\Support\Carbon::parse($m->moved_on)->format('d-m-Y') }}</td><td>{{ $types[$m->type] ?? $m->type }}</td><td>{{ $m->doc_no }}</td><td class="strong">{{ $m->part_number }}</td><td class="num">{{ (float) $m->qty_in }}</td>
                        <td><input type="number" step="0.0001" min="0" class="form-control" style="max-width:140px" wire:model="values.{{ $m->id }}"></td>
                        <td><button type="button" class="btn btn-outline" wire:click="saveValue({{ $m->id }})">Save</button></td></tr>
                @endforeach</tbody>
            </table></div>
        </div>
    @endif
</div>

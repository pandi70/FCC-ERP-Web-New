@php $fmt = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : $v; @endphp
<div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-chart-column"></i>Product release reports</h2></div>
        <div class="card-body">
            <div class="fgrid">
                <div class="form-group"><label>Report</label><select class="form-control" wire:model.live="report">@foreach ($reports as $k => [$label])<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                @if ($reports[$report][1])
                    <div class="form-group"><label>{{ $report === 'otd' ? 'Invoice date from' : 'MS-4C/4B from' }}</label><input type="date" class="form-control" wire:model="from">@error('from')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>To</label><input type="date" class="form-control" wire:model="to">@error('to')<span class="error">{{ $message }}</span>@enderror</div>
                @endif
                @if (in_array($report, ['ms6c', 'schedule'], true))
                    <div class="form-group"><label>Serial number</label><input type="text" class="form-control" wire:model="serial" placeholder="All"></div>
                @endif
            </div>
            @if (in_array($report, ['ms6c', 'ms6c_weeks'], true))<p class="muted">Open valves with an MS-4C/4B whose FG date is empty or in this month. MS-6C quantity = quantity less what shipped before the 1st of this month. Weeks start on Sunday; week 1 holds 1 January.</p>@endif
            @if (in_array($report, ['schedule', 'otd', 'ms6c', 'ms6c_weeks'], true))<p class="muted">Invoices and shipments come from the old invoicing, imported nightly.</p>@endif
        </div>
        <div class="card-footer"><button type="button" class="btn btn-primary" wire:click="show"><i class="fa-solid fa-eye"></i> Show</button>
            <button type="button" class="btn btn-outline" wire:click="export"><i class="fa-solid fa-file-csv"></i> Excel (CSV)</button></div>
    </div>

    @if ($shown)
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-table"></i>{{ $reports[$report][0] }} ({{ $total }})</h2>@if ($total > 500)<span class="muted">First 500 shown; the CSV has all rows.</span>@endif</div>
            <div class="table-wrap"><table class="list">
                @if ($rows->isEmpty())<tbody><tr><td class="muted">Nothing for this selection.</td></tr></tbody>
                @else
                    <thead><tr>@foreach (array_keys($rows->first()) as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($rows as $i => $r)<tr wire:key="r-{{ $i }}">@foreach ($r as $v)<td>{{ $fmt($v) }}</td>@endforeach</tr>@endforeach</tbody>
                @endif
            </table></div>
        </div>
    @endif
</div>

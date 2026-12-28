@php $fmt = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : $v; @endphp
<div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-chart-column"></i>Assembly reports</h2></div>
        <div class="card-body">
            <div class="fgrid">
                <div class="form-group"><label>Report</label><select class="form-control" wire:model.live="report">@foreach ($reports as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                @if ($dated)
                    <div class="form-group"><label>{{ ['wip' => 'MS-4B from', 'subassembly' => 'AIR date from'][$report] ?? 'From' }}</label><input type="date" class="form-control" wire:model="from">@error('from')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>To</label><input type="date" class="form-control" wire:model="to">@error('to')<span class="error">{{ $message }}</span>@enderror</div>
                @endif
                @if ($options !== [])
                    <div class="form-group"><label>Show</label><select class="form-control" wire:model="option">@foreach ($options as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                @endif
                @if ($report === 'spares')
                    @foreach (['customer' => 'Customer', 'wo' => 'WO number', 'serial' => 'Serial number', 'part' => 'Part number'] as $k => $label)
                        <div class="form-group"><label>{{ $label }}</label><input type="text" class="form-control" wire:model="filter.{{ $k }}"></div>
                    @endforeach
                @endif
            </div>
            @if ($report === 'actuators')<p class="muted">Actuator part numbers (1060, 1062, 1063) on the BOMs of serials not yet despatched.</p>@endif
        </div>
        <div class="card-footer"><button type="button" class="btn btn-primary" wire:click="show"><i class="fa-solid fa-eye"></i> Show</button>
            <button type="button" class="btn btn-outline" wire:click="export"><i class="fa-solid fa-file-csv"></i> Excel (CSV)</button></div>
    </div>

    @if ($shown)
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-table"></i>{{ $reports[$report] }} ({{ $total }})</h2>@if ($total > 500)<span class="muted">First 500 shown; the CSV has all rows.</span>@endif</div>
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

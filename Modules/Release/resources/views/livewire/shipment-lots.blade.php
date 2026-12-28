@php($d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : '')
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-truck-ramp-box"></i>Shipment Lot</h2>
            <div class="toolbar">
                @can('release.shipment-lot')
                    <select class="form-control" wire:model.live="mode" aria-label="Mode"><option value="new">New</option><option value="modify">Modify</option><option value="view">View</option></select>
                @endcan
            </div></div>
        <div class="card-body">
            <div class="fgrid">
                <div class="form-group"><label>WO number</label>
                    <input type="text" class="form-control" wire:model="wo" list="lot-orders" placeholder="{{ $mode === 'view' ? 'All' : '' }}">
                    <datalist id="lot-orders">@foreach ($orders as $o)<option value="{{ $o }}">@endforeach</datalist>
                    @error('wo')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Serial number</label><input type="text" class="form-control" wire:model="serial" placeholder="All"></div>
                @if ($mode === 'view')
                    <div class="form-group" style="align-self:end"><label><input type="checkbox" wire:model="withLot"> With a lot only</label></div>
                @endif
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-primary" wire:click="search"><i class="fa-solid fa-magnifying-glass"></i> Search</button></div>
            </div>
        </div>
    </div>

    @if ($shown)
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-list"></i>Serials ({{ number_format($rows->count()) }})</h2>
                <div class="toolbar">
                    @if ($mode === 'view')
                        <button type="button" class="btn btn-outline" wire:click="export"><i class="fa-solid fa-file-csv" style="color:#1b7f3b"></i> Export</button>
                    @else
                        <input type="text" class="form-control" wire:model="lot" placeholder="Lot number" aria-label="Lot number" style="width:120px">
                        <button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save lot for {{ count($selected) }} selected</button>
                    @endif
                </div></div>
            @error('lot')<div class="alert alert-danger">{{ $message }}</div>@enderror
            @error('serials')<div class="alert alert-danger">{{ $message }}</div>@enderror
            <div class="table-wrap"><table class="list">
                <thead><tr>@if ($mode !== 'view')<th></th>@endif<th>Customer</th><th>WO number</th><th>Serial number</th><th>Description</th><th>Partial shipment</th><th>Final destination</th><th>Site location</th><th>Ship to</th><th>SCOMET</th>
                    <th>MS-4C/4B</th><th>MS-5C</th><th>Planned lot</th><th>Lot</th>@if ($mode === 'view')<th>MS-6B</th><th>MS-6C</th><th>BOA-6C</th><th>Expected shipment</th><th>Last updated</th>@endif</tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr wire:key="lot-{{ $r->serial_no }}">
                        @if ($mode !== 'view')<td><input type="checkbox" wire:model.live="selected" value="{{ $r->serial_no }}" aria-label="Select {{ $r->serial_no }}"></td>@endif
                        <td>{{ $r->customer }}</td><td class="strong">{{ $r->wo_no }}</td><td>{{ $r->serial_no }}</td><td>{{ $r->description }}</td><td>{{ $r->cr->partial ?? '' }}</td><td>{{ $r->cr->destination ?? '' }}</td><td>{{ $r->cr->site ?? '' }}</td>
                        <td>{{ $r->ship_to_code ?: 'A' }}</td><td>{{ $r->cr ? ($r->cr->scomet ? 'Yes' : 'No') : '' }}</td><td>{{ $d($r->ms4) }}</td><td>{{ $d($r->ms5) }}</td><td>{{ $r->planned_lot }}</td><td class="strong">{{ $r->lot_no }}</td>
                        @if ($mode === 'view')<td>{{ $d($r->ms6b) }}</td><td>{{ $d($r->ms6c) }}</td><td>{{ $r->boa6c }}</td><td>{{ $d($r->expected) }}</td><td>{{ $r->lot_updated_by }} {{ $d($r->lot_updated_at) }}</td>@endif
                    </tr>
                @empty
                    <tr><td colspan="19"><div class="empty-state"><i class="fa-solid fa-truck-ramp-box"></i>No serials found.</div></td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
    @endif
</div>

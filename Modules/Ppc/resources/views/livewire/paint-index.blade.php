<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @can('ppc.paint')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-fill-drip"></i>{{ $replace ? 'Modify' : 'New' }} Paint Index</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group"><label>WO number *</label><input type="text" class="form-control" wire:model="wo" @disabled($replace)>@error('wo')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Serial number *</label><input type="text" class="form-control" wire:model="serial" @disabled($replace)>@error('serial')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>AO type *</label><select class="form-control" wire:model="type" @disabled($replace)><option value="">Choose</option>@foreach ($types as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>@error('type')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Coating code *</label><select class="form-control" wire:model="coating"><option value="">Choose</option>@foreach ($coatings as $c)<option>{{ $c }}</option>@endforeach</select>@error('coating')<span class="error">{{ $message }}</span>@enderror</div>
                </div>
                @if ($coatings === [])<p class="muted">No coating system is set up yet. Add them under PPC Masters.</p>@endif
                <button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button>
            </div>
            <div class="card-footer">
                <div class="toolbar">
                    <input type="file" wire:model="sheet" accept=".xlsx,.xls,.csv" aria-label="Excel file">
                    <button type="button" class="btn btn-outline" wire:click="upload"><i class="fa-solid fa-file-excel" style="color:#1b7f3b"></i> Upload</button>
                    <span class="muted">Columns: WO number, serial number, AO type code, coating code. First row is the heading.</span>
                </div>
                @error('sheet')<span class="error">{{ $message }}</span>@enderror
            </div>
        </div>
    @endcan
    <div class="card" style="margin-top:14px">
        <div class="card-header"><h2><i class="fa-solid fa-fill-drip"></i>Paint Index ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar"><div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="WO or serial"></div></div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>WO number</th><th>Serial number</th><th>AO type</th><th>Coating code</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="pi-{{ $r->id }}"><td class="strong">{{ $r->wo_no }}</td><td>{{ $r->serial_no }}</td><td>{{ $types[$r->ao_type] ?? $r->ao_type }}</td><td>{{ $r->coating_code }}</td><td class="num">@can('ppc.paint')<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $r->id }})" title="Modify"><i class="fa-solid fa-pen-to-square"></i></button>@endcan</td></tr>
            @empty
                <tr><td colspan="5"><div class="empty-state"><i class="fa-solid fa-fill-drip"></i>No paint index yet.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

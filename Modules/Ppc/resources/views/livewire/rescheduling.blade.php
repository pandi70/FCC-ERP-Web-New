<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @can('ppc.reschedule')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-calendar-days"></i>Reschedule MS-5C</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group"><label>WO number</label><input type="text" class="form-control" value="{{ $wo }}" disabled></div>
                    <div class="form-group"><label>Serial number</label><input type="text" class="form-control" value="{{ $serial }}" disabled>@error('serial')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>MS-5C date</label><input type="date" class="form-control" wire:model="date">@error('date')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group" style="align-self:end"><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
                </div>
                <p class="muted">Choose a serial from the list below.</p>
            </div>
            <div class="card-footer">
                <div class="toolbar">
                    <input type="file" wire:model="sheet" accept=".xlsx,.xls,.csv" aria-label="Excel file">
                    <button type="button" class="btn btn-outline" wire:click="upload"><i class="fa-solid fa-file-excel" style="color:#1b7f3b"></i> Upload</button>
                    <span class="muted">Columns: WO number, serial number, MS-5C date. First row is the heading.</span>
                </div>
                @error('sheet')<span class="error">{{ $message }}</span>@enderror
            </div>
        </div>
    @endcan
    <div class="card" style="margin-top:14px">
        <div class="card-header"><h2><i class="fa-solid fa-calendar-days"></i>Serials ({{ number_format($rows->count()) }})</h2>
            <div class="toolbar">
                <input type="text" class="form-control" wire:model.live.debounce.300ms="fWo" placeholder="WO number" aria-label="WO number">
                <input type="text" class="form-control" wire:model.live.debounce.300ms="fSerial" placeholder="Serial number" aria-label="Serial number">
            </div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>WO number</th><th>Serial number</th><th>Tag</th><th>MS-5C date</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="rs-{{ $r->serial_no }}"><td class="strong">{{ $r->wo_no }}</td><td>{{ $r->serial_no }}</td><td>{{ $r->tag_no }}</td><td>{{ $r->ms5c_date ? \Illuminate\Support\Carbon::parse($r->ms5c_date)->format('d-m-Y') : '' }}</td>
                    <td class="num">@can('ppc.reschedule')<button type="button" class="btn btn-sm btn-edit" wire:click="pick('{{ $r->wo_no }}', '{{ $r->serial_no }}', '{{ $r->ms5c_date }}')" title="Choose"><i class="fa-solid fa-pen-to-square"></i></button>@endcan</td></tr>
            @empty
                <tr><td colspan="5"><div class="empty-state"><i class="fa-solid fa-calendar-days"></i>No serials to reschedule.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
</div>

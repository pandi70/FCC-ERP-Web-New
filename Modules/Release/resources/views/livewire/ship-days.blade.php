<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-business-time"></i>FG to ship days per WO type</h2>
            @can('release.masters')
                <div class="toolbar">
                    <input type="text" class="form-control" wire:model="newCode" placeholder="New WO type code" aria-label="New WO type code" style="width:160px">
                    <button type="button" class="btn btn-outline" wire:click="add"><i class="fa-solid fa-plus"></i> Add</button>
                </div>
            @endcan
        </div>
        @error('newCode')<div class="alert alert-danger">{{ $message }}</div>@enderror
        <div class="card-body"><p class="muted">The WO type code is the letters at the end of the WO number (260001VD is VD). BOA-6C = FG to pack + pack to ship days.</p></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>WO type code</th><th>WO type</th><th>FG to pack days</th><th>Pack to ship days</th><th>BOA-6C</th><th></th></tr></thead>
            <tbody>
            @foreach ($rows as $r)
                <tr wire:key="sd-{{ $r->code }}"><td class="strong">{{ $r->code }}</td><td>{{ $r->name }}</td>
                    @can('release.masters')
                        <td><input type="number" min="0" max="365" class="form-control" wire:model="days.{{ $r->code }}.fg_to_pack" aria-label="FG to pack days for {{ $r->code }}" style="width:100px">@error("days.{$r->code}.fg_to_pack")<span class="error">{{ $message }}</span>@enderror</td>
                        <td><input type="number" min="0" max="365" class="form-control" wire:model="days.{{ $r->code }}.pack_to_ship" aria-label="Pack to ship days for {{ $r->code }}" style="width:100px">@error("days.{$r->code}.pack_to_ship")<span class="error">{{ $message }}</span>@enderror</td>
                    @else
                        <td>{{ $r->fg_to_pack }}</td><td>{{ $r->pack_to_ship }}</td>
                    @endcan
                    <td>{{ $r->saved ? $r->fg_to_pack + $r->pack_to_ship : '' }}</td>
                    <td class="num">@can('release.masters')<button type="button" class="btn btn-sm btn-primary" wire:click="save('{{ $r->code }}')"><i class="fa-solid fa-floppy-disk"></i> Save</button>@endcan</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
</div>

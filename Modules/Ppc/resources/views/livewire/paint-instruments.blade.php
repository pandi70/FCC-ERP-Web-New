<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @can('ppc.paint')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-gauge"></i>{{ $planId ? 'Modify' : 'New' }} plan</h2></div>
            <div class="card-body">
                @error('lines')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                <div class="fgrid"><div class="form-group"><label>Date</label><input type="date" class="form-control" wire:model="date" @disabled($planId)>@error('date')<span class="error">{{ $message }}</span>@enderror</div></div>
            </div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Instrument type</th><th>Equipment</th><th>Calibrated on</th><th>Due on</th><th></th></tr></thead>
                <tbody>@foreach ($lines as $i => $l)
                    <tr wire:key="pl-{{ $i }}"><td><select class="form-control" wire:model="lines.{{ $i }}.inst_type" aria-label="Instrument type"><option value="">Choose</option>@foreach ($types as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>@error("lines.{$i}.inst_type")<span class="error">{{ $message }}</span>@enderror</td>
                        <td><input type="text" class="form-control" maxlength="30" wire:model="lines.{{ $i }}.equipment" aria-label="Equipment">@error("lines.{$i}.equipment")<span class="error">{{ $message }}</span>@enderror</td>
                        <td><input type="date" class="form-control" wire:model="lines.{{ $i }}.calibrated_on" aria-label="Calibrated on"></td>
                        <td><input type="date" class="form-control" wire:model="lines.{{ $i }}.due_on" aria-label="Due on"></td>
                        <td><button type="button" class="btn-link" wire:click="removeLine({{ $i }})" aria-label="Remove"><i class="fa-solid fa-xmark"></i></button></td></tr>
                @endforeach</tbody>
            </table></div>
            <div class="card-footer"><div class="toolbar"><button type="button" class="btn btn-outline" wire:click="addLine"><i class="fa-solid fa-plus"></i> Add instrument</button><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button></div></div>
        </div>
    @endcan
    <div class="card" style="margin-top:14px">
        <div class="card-header"><h2><i class="fa-solid fa-gauge"></i>Plans</h2></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>Plan number</th><th>Date</th><th class="num">Instruments</th><th></th></tr></thead>
            <tbody>
            @forelse ($plans as $p)
                <tr wire:key="pp-{{ $p->id }}"><td class="strong">{{ $p->pi_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($p->pi_date)->format('d-m-Y') }}</td><td class="num">{{ $p->instruments }}</td><td class="num">@can('ppc.paint')<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $p->id }})" title="Modify"><i class="fa-solid fa-pen-to-square"></i></button>@endcan</td></tr>
            @empty
                <tr><td colspan="4"><div class="empty-state"><i class="fa-solid fa-gauge"></i>No plans yet.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
</div>

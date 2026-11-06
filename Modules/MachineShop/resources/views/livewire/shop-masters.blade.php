<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-gear"></i>Machines ({{ $machines->count() }})</h2></div>
        @can('machineshop.masters')
            <div class="card-body fgrid">
                <div class="form-group"><label>Code *</label><input type="text" class="form-control" maxlength="20" wire:model="machine.code">@error('machine.code')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Name *</label><input type="text" class="form-control" maxlength="120" wire:model="machine.name">@error('machine.name')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Type</label><input type="text" class="form-control" maxlength="60" wire:model="machine.machine_type"></div>
                <div class="form-group"><label>Make</label><input type="text" class="form-control" maxlength="80" wire:model="machine.make"></div>
                <div class="form-group"><label>Hourly cost *</label><input type="number" step="any" min="0" class="form-control" wire:model="machine.hourly_cost">@error('machine.hourly_cost')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="align-self:end"><label style="display:flex;gap:6px;align-items:center"><input type="checkbox" wire:model="machine.inactive"> Inactive</label></div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="saveMachine"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
            </div>
        @endcan
        <div class="table-wrap"><table class="list"><thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Make</th><th class="num">Hourly cost</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($machines as $m)<tr wire:key="m{{ $m->id }}"><td class="strong">{{ $m->code }}</td><td>{{ $m->name }}</td><td>{{ $m->machine_type }}</td><td>{{ $m->make }}</td><td class="num">{{ number_format((float) $m->hourly_cost, 2) }}</td><td><span class="badge {{ $m->inactive ? 'badge-gray' : 'badge-green' }}">{{ $m->inactive ? 'Inactive' : 'Active' }}</span></td>
                <td>@can('machineshop.masters')<button type="button" class="btn btn-sm btn-edit" wire:click="editMachine({{ $m->id }})" title="Edit"><i class="fa-solid fa-pen"></i></button>@endcan</td></tr>@empty<tr><td colspan="7"><div class="empty-state">No machines.</div></td></tr>@endforelse</tbody></table></div>
    </div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-screwdriver-wrench"></i>Operations ({{ $operations->count() }})</h2></div>
        @can('machineshop.masters')
            <div class="card-body fgrid">
                <div class="form-group"><label>Code *</label><input type="text" class="form-control" maxlength="20" wire:model="operation.code">@error('operation.code')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Name *</label><input type="text" class="form-control" maxlength="120" wire:model="operation.name">@error('operation.name')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="align-self:end"><label style="display:flex;gap:6px;align-items:center"><input type="checkbox" wire:model="operation.stellite"> Stellite</label></div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="saveOperation"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
            </div>
        @endcan
        <div class="table-wrap"><table class="list"><thead><tr><th>Code</th><th>Name</th><th>Stellite</th><th></th></tr></thead>
            <tbody>@forelse ($operations as $o)<tr wire:key="o{{ $o->id }}"><td class="strong">{{ $o->code }}</td><td>{{ $o->name }}</td><td>{{ $o->stellite ? 'Yes' : '' }}</td><td>@can('machineshop.masters')<button type="button" class="btn btn-sm btn-edit" wire:click="editOperation({{ $o->id }})" title="Edit"><i class="fa-solid fa-pen"></i></button>@endcan</td></tr>@empty<tr><td colspan="4"><div class="empty-state">No operations.</div></td></tr>@endforelse</tbody></table></div>
    </div>
</div>

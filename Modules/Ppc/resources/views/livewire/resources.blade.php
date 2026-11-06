<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @can('ppc.resources')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-screwdriver-wrench"></i>Production resource</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group"><label>Part number *</label><input type="text" class="form-control" maxlength="60" wire:model="form.part_number">@error('form.part_number')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Resource group *</label><select class="form-control" wire:model.live="form.group_code"><option value="">Choose</option>@foreach ($groups as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>@error('form.group_code')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Resource sub-group *</label><select class="form-control" wire:model="form.sub_group_code"><option value="">Choose</option>@foreach ($subGroups as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>@error('form.sub_group_code')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Capability *</label><input type="text" class="form-control" maxlength="50" wire:model="form.capability">@error('form.capability')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Calibration status *</label><select class="form-control" wire:model="form.calib_status"><option value="">Choose</option>@foreach ($calibs as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>@error('form.calib_status')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Next assessment *</label><input type="date" class="form-control" wire:model="form.next_assess_on">@error('form.next_assess_on')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Expected replacement *</label><input type="date" class="form-control" wire:model="form.replace_on">@error('form.replace_on')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Available qty *</label><input type="number" min="0" class="form-control" wire:model="form.avail_qty">@error('form.avail_qty')<span class="error">{{ $message }}</span>@enderror</div>
                    <label class="form-check" style="align-self:end"><input type="checkbox" wire:model="form.max_flag"> <span>Maximum capability</span></label>
                    <label class="form-check" style="align-self:end"><input type="checkbox" wire:model="form.active"> <span>Active</span></label>
                </div>
                <button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button>
            </div>
        </div>
    @endcan
    <div class="card" style="margin-top:14px">
        <div class="card-header"><h2><i class="fa-solid fa-screwdriver-wrench"></i>Resources ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <select class="form-control" wire:model.live="fGroup" aria-label="Resource group"><option value="">All groups</option>@foreach ($groups as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>
                <label class="form-check"><input type="checkbox" wire:model.live="fMax"> <span>Maximum only</span></label>
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Part or capability"></div>
            </div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>Part number</th><th>Description</th><th class="num">Available</th><th>Group</th><th>Sub-group</th><th>Capability</th><th>Calibration</th><th>Next assessment</th><th>Replacement</th><th>Maxi</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="res-{{ $r->id }}"><td class="strong">{{ $r->part_number }}</td><td>{{ $r->description }}</td><td class="num">{{ $r->avail_qty }}</td><td>{{ $r->group_name }}</td><td>{{ $r->sub_group }}</td><td>{{ $r->capability }}</td><td>{{ $r->calibration }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->next_assess_on)->format('d-m-Y') }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->replace_on)->format('d-m-Y') }}</td><td>{{ $r->max_flag ? 'Max' : '-' }}</td><td>{{ $r->active ? 'Active' : 'In-active' }}</td>
                    <td class="num">@can('ppc.resources')<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $r->id }})" title="Modify"><i class="fa-solid fa-pen-to-square"></i></button>@endcan</td></tr>
            @empty
                <tr><td colspan="12"><div class="empty-state"><i class="fa-solid fa-screwdriver-wrench"></i>No resources yet.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

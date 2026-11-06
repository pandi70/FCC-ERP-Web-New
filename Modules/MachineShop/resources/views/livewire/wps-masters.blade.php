@php($names = $baseRows->pluck('description', 'id'))
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-table-list"></i>WPS base master ({{ $baseRows->count() }})</h2></div>
        @can('machineshop.masters')
            <div class="card-body fgrid">
                <div class="form-group"><label>Kind *</label><select class="form-control" wire:model="base.kind">@foreach ($kinds as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                <div class="form-group" style="grid-column:span 2"><label>Description *</label><input type="text" class="form-control" maxlength="120" wire:model="base.description">@error('base.description')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="saveBase"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
            </div>
        @endcan
        <div class="table-wrap"><table class="list"><thead><tr><th>Kind</th><th>Values</th></tr></thead>
            <tbody>@foreach ($kinds as $k => $label)<tr><td class="strong">{{ $label }}</td><td class="wrap">{{ implode(', ', $byKind[$k] ?? []) }}</td></tr>@endforeach</tbody></table></div>
    </div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-file-lines"></i>WPS document master ({{ $docs->count() }})</h2></div>
        @can('machineshop.masters')
            <div class="card-body fgrid">
                <div class="form-group"><label>WPS number *</label><input type="text" class="form-control" maxlength="40" wire:model="doc.wps_number">@error('doc.wps_number')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Issue number *</label><input type="number" min="0" class="form-control" wire:model="doc.issue_number">@error('doc.issue_number')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Description</label><input type="text" class="form-control" maxlength="255" wire:model="doc.description"></div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="saveDoc"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
            </div>
        @endcan
        <div class="table-wrap"><table class="list"><thead><tr><th>WPS number</th><th class="num">Issue</th><th>Description</th><th>Status</th></tr></thead>
            <tbody>@forelse ($docs as $d)<tr wire:key="d{{ $d->id }}"><td class="strong">{{ $d->wps_number }}</td><td class="num">{{ $d->issue_number }}</td><td>{{ $d->description }}</td><td><span class="badge {{ $d->active ? 'badge-green' : 'badge-gray' }}">{{ $d->active ? 'Active' : 'In-active' }}</span></td></tr>@empty<tr><td colspan="4"><div class="empty-state">No WPS documents.</div></td></tr>@endforelse</tbody></table></div>
    </div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-fire"></i>WPS master ({{ $wpsRows->count() }})</h2></div>
        @can('machineshop.masters')
            <div class="card-body fgrid">
                @foreach (['weld_type' => 'weld_type_id', 'process' => 'process_id', 'base_material' => 'base_material_id', 'filler_metal' => 'filler_metal_id', 'thickness' => 'thickness_id'] as $k => $f)
                    <div class="form-group"><label>{{ $kinds[$k] }} *</label><select class="form-control" wire:model="wps.{{ $f }}"><option value="">—</option>@foreach ($byKind[$k] ?? [] as $id => $v)<option value="{{ $id }}">{{ $v }}</option>@endforeach</select>@error("wps.$f")<span class="error">{{ $message }}</span>@enderror</div>
                @endforeach
                <div class="form-group"><label>WPS document *</label><select class="form-control" wire:model="wps.wps_doc_id"><option value="">—</option>@foreach ($activeDocs as $id => $v)<option value="{{ $id }}">{{ $v }}</option>@endforeach</select>@error('wps.wps_doc_id')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Qualified on</label><input type="date" class="form-control" wire:model="wps.qualified_on"></div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="saveWps"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
            </div>
        @endcan
        <div class="table-wrap"><table class="list"><thead><tr><th>WPS</th><th>Weld type</th><th>Process</th><th>Base material</th><th>Filler metal</th><th>Thickness</th></tr></thead>
            <tbody>@forelse ($wpsRows as $w)<tr wire:key="w{{ $w->id }}"><td class="strong">{{ $w->wps_number }}</td><td>{{ $names[$w->weld_type_id] ?? '' }}</td><td>{{ $names[$w->process_id] ?? '' }}</td><td>{{ $names[$w->base_material_id] ?? '' }}</td><td>{{ $names[$w->filler_metal_id] ?? '' }}</td><td>{{ $names[$w->thickness_id] ?? '' }}</td></tr>@empty<tr><td colspan="6"><div class="empty-state">No WPS yet.</div></td></tr>@endforelse</tbody></table></div>
    </div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-link"></i>WPS material code mapping ({{ $maps->count() }})</h2></div>
        @can('machineshop.masters')
            <div class="card-body fgrid">
                <div class="form-group"><label>Material code *</label><input type="text" class="form-control" maxlength="40" wire:model="map.material_code">@error('map.material_code')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Operation *</label><select class="form-control" wire:model="map.operation_code"><option value="">—</option>@foreach ($operations as $c => $v)<option value="{{ $c }}">{{ $v }}</option>@endforeach</select>@error('map.operation_code')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>WPS document *</label><select class="form-control" wire:model="map.wps_doc_id"><option value="">—</option>@foreach ($activeDocs as $id => $v)<option value="{{ $id }}">{{ $v }}</option>@endforeach</select>@error('map.wps_doc_id')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="saveMap"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
            </div>
        @endcan
        <div class="table-wrap"><table class="list"><thead><tr><th>Material code</th><th>Operation</th><th>WPS</th></tr></thead>
            <tbody>@forelse ($maps as $m)<tr><td class="strong">{{ $m->material_code }}</td><td>{{ $operations[$m->operation_code] ?? $m->operation_code }}</td><td>{{ $m->wps_number }}</td></tr>@empty<tr><td colspan="3"><div class="empty-state">No mappings.</div></td></tr>@endforelse</tbody></table></div>
    </div>
</div>

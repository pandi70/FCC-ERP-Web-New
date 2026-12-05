@php
    $globe = in_array((string) ($trim['product_series'] ?? ''), $cfg['globe'], true);
    $h3 = 'margin:14px 0 8px;font-size:14px;font-weight:600';
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif

    @if ($showForm)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-pen-to-square"></i>{{ $editing ? 'Change trim designation' : 'New trim designation' }}</h2>
                @if ($preview)<span class="badge badge-blue" style="font-size:14px">{{ $preview }}</span>@endif</div>
            <div class="card-body">
                @error('trim')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                @error('trim.components')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                <div class="fgrid">
                    <div class="form-group"><label>Product series *</label><select class="form-control" wire:model.live="trim.product_series" @disabled($editing)>@foreach ($cfg['series'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>@error('trim.product_series')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Std / Spl *</label><select class="form-control" wire:model.live="trim.std_spl"><option value="0">Std</option><option value="1">Spl</option></select></div>
                    <div class="form-group"><label>Construction *</label><select class="form-control" wire:model="trim.construction"><option value="">Choose</option>@foreach ($cfg['constructions'] as $k => $v)<option value="{{ $k }}">{{ $k }} - {{ $v }}</option>@endforeach</select>@error('trim.construction')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>{{ $globe ? 'Plug' : 'Disc' }} material *</label><select class="form-control" wire:model="trim.plug_moc"><option value="">Choose</option>@foreach ($grades as $k => $v)<option value="{{ $k }}">{{ $k }} - {{ $v }}</option>@endforeach
                        @if (($trim['plug_moc'] ?? '') !== '' && ! isset($grades[$trim['plug_moc']]))<option value="{{ $trim['plug_moc'] }}">{{ $trim['plug_moc'] }}</option>@endif</select>@error('trim.plug_moc')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Running number *</label><input type="text" class="form-control" maxlength="10" wire:model.live.debounce.400ms="trim.logic_no">@error('trim.logic_no')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>GA number{{ $globe ? ' *' : '' }}</label><input type="text" class="form-control" maxlength="20" list="trim-ga" wire:model="trim.ga_num"><datalist id="trim-ga">@foreach ($gaNums as $g)<option value="{{ $g }}"></option>@endforeach</datalist>@error('trim.ga_num')<span class="error">{{ $message }}</span>@enderror</div>
                    @if ($globe)
                        <div class="form-group"><label>Trim type</label><input type="text" class="form-control" maxlength="10" wire:model="trim.trim_type"></div>
                        <div class="form-group"><label>Plug-stem connection</label><input type="text" class="form-control" maxlength="10" wire:model="trim.plug_stem_con"></div>
                        <div class="form-group"><label>Material form combination</label><input type="text" class="form-control" maxlength="10" list="trim-mf" wire:model="trim.matl_form_combination"><datalist id="trim-mf">@foreach ($matlForms as $m)<option value="{{ $m }}"></option>@endforeach</datalist></div>
                    @endif
                    <div class="form-group"><label>Status</label><select class="form-control" wire:model="trim.part_status">@foreach ($statuses as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                </div>
                <div class="toolbar" style="margin:6px 0 4px">
                    <label class="form-check"><input type="checkbox" wire:model.live="trim.nace"> <span>NACE</span></label>
                    <label class="form-check"><input type="checkbox" wire:model.live="trim.soft_seat"> <span>Soft seat</span></label>
                    @if (($trim['product_series'] ?? '') === '21')
                        <label class="form-check"><input type="checkbox" wire:model.live="trim.laminated"> <span>Laminated</span></label>
                    @else
                        <label class="form-check"><input type="checkbox" wire:model.live="trim.firesafe"> <span>Fire safe</span></label>
                    @endif
                </div>
                <h3 style="{{ $h3 }}">Materials</h3>
                <div class="fgrid">
                    @foreach ($cfg['materials'] as $k => [$label])
                        <div class="form-group"><label>{{ $label }}</label><input type="text" class="form-control" maxlength="20" wire:model="trim.materials.{{ $k }}"></div>
                    @endforeach
                </div>
                <h3 style="{{ $h3 }}">Components</h3>
                <div class="fgrid">
                    @foreach ($cfg['components'][$globe ? 'globe' : 'butterfly'] as $k => [$label])
                        <div class="form-group"><label>{{ $label }}</label><input type="text" class="form-control" maxlength="60" wire:model="trim.components.{{ $k }}"></div>
                    @endforeach
                </div>
                <div class="fgrid">
                    <div class="form-group"><label>Remarks</label><input type="text" class="form-control" maxlength="500" wire:model="trim.remarks"></div>
                    @if (($trim['std_spl'] ?? '0') === '1')<div class="form-group"><label>Special remarks *</label><input type="text" class="form-control" maxlength="500" wire:model="trim.spl_remarks">@error('trim.spl_remarks')<span class="error">{{ $message }}</span>@enderror</div>@endif
                </div>
                <div class="toolbar"><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button><button type="button" class="btn btn-outline" wire:click="cancel">Cancel</button></div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-gears"></i>Trim material designations ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <select class="form-control" wire:model.live="series"><option value="">All series</option>@foreach ($cfg['series'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Designation, code, GA" wire:model.live.debounce.400ms="search"></div>
                @can('bom.std.edit')<button type="button" class="btn btn-primary btn-sm" wire:click="create"><i class="fa-solid fa-plus"></i> New</button>@endcan
            </div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>Designation</th><th>Series</th><th>Construction</th><th>Material</th><th>Suffix</th><th>GA</th><th>Components</th><th>Std / Spl</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                @php($parts = (array) json_decode((string) $r->components, true))
                <tr wire:key="t{{ $r->id }}">
                    <td class="strong">{{ $r->designation }}</td><td>{{ $r->product_series }}</td>
                    <td>{{ $r->construction }}@if (isset($cfg['constructions'][$r->construction])) <span class="muted">{{ $cfg['constructions'][$r->construction] }}</span>@endif</td>
                    <td>{{ $r->plug_moc }}@if (isset($grades[$r->plug_moc])) <span class="muted">{{ $grades[$r->plug_moc] }}</span>@endif</td>
                    <td>{{ $r->suffix }}</td><td>{{ $r->ga_num }}</td>
                    <td class="muted">{{ \Illuminate\Support\Str::limit(implode(', ', $parts), 70) }}</td>
                    <td>{{ $r->std_spl ? 'Spl' : 'Std' }}</td><td>{{ $statuses[$r->part_status] ?? $r->part_status }}</td>
                    <td>@can('bom.std.edit')<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $r->id }})" title="Change"><i class="fa-solid fa-pen-to-square"></i></button>@endcan</td>
                </tr>
            @empty
                <tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-gears"></i>No trim designations found.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

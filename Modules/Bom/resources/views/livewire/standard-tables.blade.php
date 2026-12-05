@php
    $num = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-table-cells"></i>Standard table</h2>
            <div class="toolbar">
                <select class="form-control" wire:model.live="table" style="min-width:300px">
                    @foreach ($groups as $group => $list)
                        <optgroup label="{{ $group }}">
                            @foreach ($list as $t)<option value="{{ $t['code'] }}">{{ $t['code'] }} - {{ $t['name'] }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
                @can('bom.std.edit')<button type="button" class="btn btn-primary btn-sm" wire:click="create"><i class="fa-solid fa-plus"></i> New row</button>@endcan
            </div>
        </div>
        <div class="card-body">
            <div class="fgrid">
                @foreach ($def['params'] as $key => $label)
                    <div class="form-group"><label>{{ $label }}</label>
                        <select class="form-control" wire:model.live="filter.{{ $key }}"><option value="">All</option>
                            @foreach ($values[$key] ?? [] as $v)<option value="{{ $v }}">{{ $v }}</option>@endforeach
                        </select></div>
                @endforeach
                <div class="form-group"><label>Status</label><select class="form-control" wire:model.live="status"><option value="">All</option>@foreach ($statuses as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="form-group"><label>Std / Spl</label><select class="form-control" wire:model.live="category"><option value="">All</option>@foreach ($categories as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="form-group"><label>Temporary</label><select class="form-control" wire:model.live="temp"><option value="">All</option><option value="0">No</option><option value="1">Yes</option></select></div>
                <div class="form-group"><label>Part code</label><input type="search" class="form-control" placeholder="Code contains" wire:model.live.debounce.400ms="code"></div>
            </div>
        </div>
    </div>

    @if ($showForm)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-pen-to-square"></i>{{ $editing ? 'Change row' : 'New row' }} in {{ $table }} - {{ $def['name'] }}</h2></div>
            <div class="card-body">
                @error('row')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                @error('row.params')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                @error('row.parts')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                <div class="fgrid">
                    <div class="form-group"><label>Std / Spl *</label><select class="form-control" wire:model.live="row.category">@foreach ($categories as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>@error('row.category')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Status *</label><select class="form-control" wire:model="row.part_status">@foreach ($statuses as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>@error('row.part_status')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group" style="align-self:end"><label class="form-check"><input type="checkbox" wire:model="row.temp_flag"> <span>Temporary codes</span></label></div>
                </div>
                <h3 style="margin:14px 0 8px;font-size:14px;font-weight:600">Selection parameters</h3>
                <div class="fgrid">
                    @foreach ($def['params'] as $key => $label)
                        <div class="form-group"><label>{{ $label }}</label>
                            <input type="text" class="form-control" maxlength="60" list="std-{{ $key }}" wire:model="row.params.{{ $key }}">
                            <datalist id="std-{{ $key }}">@foreach ($values[$key] ?? [] as $v)<option value="{{ $v }}"></option>@endforeach</datalist></div>
                    @endforeach
                </div>
                <h3 style="margin:14px 0 8px;font-size:14px;font-weight:600">Parts</h3>
                <div class="fgrid">
                    @foreach ($def['parts'] as $field => [$label, $qtyField])
                        <div class="form-group"><label>{{ $label }}</label>
                            <div style="display:flex;gap:6px">
                                <input type="text" class="form-control" maxlength="60" placeholder="Code" wire:model="row.parts.{{ $field }}.code">
                                @if ($qtyField)<input type="number" step="any" min="0" class="form-control" style="max-width:90px" placeholder="Qty" wire:model="row.parts.{{ $field }}.qty">@endif
                            </div>
                            @error("row.parts.{$field}.code")<span class="error">{{ $message }}</span>@enderror
                            @error("row.parts.{$field}.qty")<span class="error">{{ $message }}</span>@enderror
                        </div>
                    @endforeach
                </div>
                <div class="form-group"><label>Remarks{{ ($row['category'] ?? '0') !== '0' ? ' *' : '' }}</label><input type="text" class="form-control" maxlength="500" wire:model="row.remarks">@error('row.remarks')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="toolbar"><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button><button type="button" class="btn btn-outline" wire:click="cancel">Cancel</button></div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>{{ $table }} - {{ $def['name'] }} ({{ number_format($rows->total()) }})</h2>
            @if ($unknown)<span class="muted"><span class="badge badge-red">code</span> = not in the part, material or part number masters</span>@endif
        </div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>Std no</th><th>Std / Spl</th>
                @foreach ($def['params'] as $label)<th>{{ $label }}</th>@endforeach
                @foreach ($def['parts'] as [$label, $qtyField])<th>{{ $label }}</th>@endforeach
                <th>Status</th><th>Remarks</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="s{{ $r->id }}">
                    <td class="strong">{{ $r->std_no }}</td>
                    <td>{{ $categories[$r->category] ?? $r->category }}@if ($r->temp_flag) <span class="badge badge-blue">Temp</span>@endif</td>
                    @foreach ($def['params'] as $key => $label)<td>{{ $r->params[$key] ?? '' }}</td>@endforeach
                    @foreach ($def['parts'] as $field => [$label, $qtyField])
                        <td style="white-space:nowrap">@if (isset($r->parts[$field]))@if (isset($unknown[$r->parts[$field]['code']]))<span class="badge badge-red">{{ $r->parts[$field]['code'] }}</span>@else{{ $r->parts[$field]['code'] }}@endif @if ($qtyField && $r->parts[$field]['qty'] !== null)<span class="muted">&times; {{ $num($r->parts[$field]['qty']) }}</span>@endif @endif</td>
                    @endforeach
                    <td>{{ $statuses[$r->part_status] ?? $r->part_status }}</td>
                    <td>{{ \Illuminate\Support\Str::limit((string) $r->remarks, 40) }}</td>
                    <td>@can('bom.std.edit')<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $r->id }})" title="Change"><i class="fa-solid fa-pen-to-square"></i></button>@endcan</td>
                </tr>
            @empty
                <tr><td colspan="{{ count($def['params']) + count($def['parts']) + 5 }}"><div class="empty-state"><i class="fa-solid fa-table-cells"></i>No rows found.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

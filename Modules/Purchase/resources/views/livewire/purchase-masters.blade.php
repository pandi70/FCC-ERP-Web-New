@php
    $fields = $def['fields'];
    $show = fn ($row, $k, $f) => match ($f[1]) {
        'bool' => $row->{$k} ? 'Yes' : '',
        'kinds' => collect(json_decode((string) $row->{$k}, true) ?: [])->map(fn ($x) => $kinds[$x] ?? $x)->implode(', '),
        'select' => ($sources[$f[2]][$row->{$k}] ?? null) ? $row->{$k}.' - '.$sources[$f[2]][$row->{$k}] : $row->{$k},
        default => $row->{$k},
    };
@endphp
<div>
    <div class="toolbar" style="margin-bottom:14px;flex-wrap:wrap">
        @foreach ($masters as $key => $label)
            <button type="button" wire:click="$set('master', '{{ $key }}')" @class(['btn btn-sm', 'btn-accent' => $master === $key, 'btn-outline' => $master !== $key])>{{ $label }}</button>
        @endforeach
    </div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif

    @if ($editing)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-pen-to-square"></i>{{ $editingId ? 'Modify' : 'New' }} {{ strtolower($def['label']) }}</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    @foreach ($fields as $k => $f)
                        @if ($f[1] === 'bool')
                            <label class="form-check" style="align-self:end"><input type="checkbox" wire:model="form.{{ $k }}"> <span>{{ $f[0] }}</span></label>
                        @elseif ($f[1] === 'kinds')
                            <div class="form-group" style="grid-column:1/-1"><label>{{ $f[0] }}</label>
                                <div class="toolbar" style="flex-wrap:wrap">@foreach ($kinds as $kv => $kl)<label class="form-check"><input type="checkbox" wire:model="form.{{ $k }}" value="{{ $kv }}"> <span>{{ $kl }}</span></label>@endforeach</div></div>
                        @elseif ($f[1] === 'select')
                            <div class="form-group"><label>{{ $f[0] }}{{ ($f[3] ?? false) ? ' *' : '' }}</label>
                                <select class="form-control" wire:model="form.{{ $k }}"><option value="">—</option>@foreach ($sources[$f[2]] as $v => $n)<option value="{{ $v }}">{{ $v }} - {{ $n }}</option>@endforeach</select>
                                @error("form.$k")<span class="error">{{ $message }}</span>@enderror</div>
                        @else
                            <div class="form-group" @if ($k === 'description') style="grid-column:span 2" @endif><label>{{ $f[0] }}{{ ($f[3] ?? false) ? ' *' : '' }}</label>
                                <input type="{{ in_array($f[1], ['int', 'num'], true) ? 'number' : 'text' }}" @if ($f[1] === 'num') step="any" @endif class="form-control" @if ($f[1] === 'text') maxlength="{{ $f[2] }}" @endif wire:model="form.{{ $k }}" @disabled($editingId && $k === 'code')>
                                @error("form.$k")<span class="error">{{ $message }}</span>@enderror</div>
                        @endif
                    @endforeach
                </div>
                <div class="toolbar" style="justify-content:flex-end;margin-top:12px">
                    <button type="button" class="btn btn-outline" wire:click="$set('editing', false)">Cancel</button>
                    <button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-table-list"></i>{{ $def['label'] }} ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Code or description"></div>
                @can($manage)<button type="button" class="btn btn-accent btn-sm" wire:click="create"><i class="fa-solid fa-plus"></i> New</button>@endcan
            </div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr>@foreach ($fields as $f)<th>{{ $f[0] }}</th>@endforeach<th class="num">Actions</th></tr></thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr wire:key="m-{{ $master }}-{{ $row->id }}">
                        @foreach ($fields as $k => $f)<td @class(['strong' => $k === 'code'])>{{ $show($row, $k, $f) }}</td>@endforeach
                        <td class="num">@can($manage)<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $row->id }})" title="Modify"><i class="fa-solid fa-pen-to-square"></i></button>@endcan</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($fields) + 1 }}"><div class="empty-state"><i class="fa-solid fa-table-list"></i>No records.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

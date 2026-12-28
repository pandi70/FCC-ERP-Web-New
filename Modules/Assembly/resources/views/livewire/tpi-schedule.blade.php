@php $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : ''; @endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-user-check"></i>TPI schedule</h2>
            <div class="toolbar" x-data="{ w: @js($wo) }">
                <input type="text" class="form-control" x-model="w" placeholder="WO number" aria-label="WO number" @keydown.enter="$wire.open(w)">
                <button type="button" class="btn btn-outline" @click="$wire.open(w)"><i class="fa-solid fa-magnifying-glass"></i> Open</button>
            </div></div>
        @error('wo')<div class="card-body"><span class="error">{{ $message }}</span></div>@enderror
        @if ($wo !== '')
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group"><label>Work order</label><input type="text" class="form-control" value="{{ $wo }}" disabled></div>
                    <div class="form-group"><label>TPI</label>
                        <div class="toolbar"><label class="form-check"><input type="radio" value="1" wire:model="applicable"> <span>Applicable</span></label>
                            <label class="form-check"><input type="radio" value="0" wire:model="applicable"> <span>Not applicable</span></label></div></div>
                    <div class="form-group"><label>TPI agency</label><input type="text" class="form-control" wire:model="agency" maxlength="100"></div>
                    <div class="form-group"><label>Remarks</label><input type="text" class="form-control" wire:model="remarks" maxlength="300"></div>
                </div>
            </div>
            @can('assembly.tpi')<div class="card-footer"><button type="button" class="btn btn-primary" wire:click="saveOrder"><i class="fa-solid fa-floppy-disk"></i> Save TPI details</button></div>@endcan
        @endif
    </div>

    @if ($serial !== '')
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-calendar-check"></i>{{ $serial }}</h2><button type="button" class="btn btn-sm btn-outline" wire:click="$set('serial', '')"><i class="fa-solid fa-xmark"></i> Close</button></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group"><label>Status</label><select class="form-control" wire:model="form.status">@foreach ($statuses as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach</select>@error('status')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Failure reason</label><input type="text" class="form-control" wire:model="form.fail_reason" maxlength="200">@error('fail_reason')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Remarks</label><input type="text" class="form-control" wire:model="form.remarks" maxlength="300"></div>
                    <div class="form-group" style="align-self:end"><label class="form-check"><input type="checkbox" wire:model="form.sales_confirmed"> <span>Sales confirmed</span></label></div>
                </div>
                <div class="table-wrap"><table class="list">
                    <thead><tr><th>Stage</th><th>Planned</th><th>Completed</th></tr></thead>
                    <tbody>@foreach ($stageNames as $k => $label)
                        <tr wire:key="st-{{ $k }}"><td>{{ $label }}</td><td><input type="date" class="form-control" wire:model="form.stages.{{ $k }}.planned"></td>
                            <td><input type="date" class="form-control" wire:model="form.stages.{{ $k }}.done">@error("stages.{$k}.done")<span class="error">{{ $message }}</span>@enderror</td></tr>
                    @endforeach</tbody>
                </table></div>
            </div>
            @can('assembly.tpi')<div class="card-footer"><button type="button" class="btn btn-primary" wire:click="saveSerial"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>@endcan
        </div>
    @endif

    @if ($wo !== '')
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-list"></i>Serials of {{ $wo }} ({{ $serials->count() }})</h2></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Serial number</th><th>Tag</th><th>Status</th><th>Stages done</th><th>Sales confirmed</th><th>Remarks</th><th></th></tr></thead>
                <tbody>@foreach ($serials as $s)
                    @php $st = json_decode((string) $s->stages, true) ?: []; @endphp
                    <tr wire:key="s-{{ $s->serial_no }}"><td class="strong">{{ $s->serial_no }}</td><td>{{ $s->tag_no }}</td><td>{{ $s->status ?? 'Not scheduled' }}</td>
                        <td>{{ collect($st)->filter(fn ($x) => ! empty($x['done']))->count() }} / {{ count($st) }}</td><td>{{ $s->sales_confirmed ? 'Yes' : '' }}</td><td>{{ $s->fail_reason ?: $s->remarks }}</td>
                        <td class="num">@can('assembly.tpi')<button type="button" class="btn btn-sm btn-edit" wire:click="pick('{{ $s->serial_no }}')" title="Schedule"><i class="fa-solid fa-pen-to-square"></i></button>@endcan</td></tr>
                @endforeach</tbody>
            </table></div>
        </div>
    @endif

    <div class="card" style="margin-top:14px">
        <div class="card-header"><h2><i class="fa-solid fa-list-check"></i>Work orders with TPI details</h2>
            <input type="text" class="form-control" style="max-width:220px" wire:model.live.debounce.300ms="search" placeholder="WO number" aria-label="Search"></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>WO number</th><th>TPI</th><th>Agency</th><th class="num">Serials done / scheduled</th><th>Updated</th><th></th></tr></thead>
            <tbody>@forelse ($orders as $o)
                <tr wire:key="w-{{ $o->wo_no }}"><td class="strong">{{ $o->wo_no }}</td><td>{{ $o->applicable ? 'Applicable' : 'Not applicable' }}</td><td>{{ $o->agency }}</td><td class="num">{{ $o->done }} / {{ $o->scheduled }}</td><td>{{ $d($o->updated_at) }}</td>
                    <td class="num"><button type="button" class="btn btn-sm btn-outline" wire:click="open('{{ $o->wo_no }}')"><i class="fa-solid fa-folder-open"></i></button></td></tr>
            @empty
                <tr><td colspan="6"><div class="empty-state"><i class="fa-solid fa-user-check"></i>No TPI schedule yet.</div></td></tr>
            @endforelse</tbody>
        </table></div>
    </div>
</div>

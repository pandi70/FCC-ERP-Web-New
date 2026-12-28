@php $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : ''; $ro = $mode === 'view'; @endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-box"></i>Packing box ready</h2>
            <div class="toolbar" x-data="{ w: @js($wo) }">
                <select class="form-control" wire:model.live="mode" aria-label="Mode"><option value="new">New</option><option value="modify">Modify</option><option value="view">View</option></select>
                <input type="text" class="form-control" x-model="w" placeholder="WO number" aria-label="WO number" @keydown.enter="$wire.openWo(w)">
                <button type="button" class="btn btn-outline" @click="$wire.openWo(w)"><i class="fa-solid fa-magnifying-glass"></i> Open</button>
            </div></div>
        @error('wo')<div class="card-body"><span class="error">{{ $message }}</span></div>@enderror
        @if ($wo !== '')
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Serial number</th><th>Tag number</th><th>Sales ex-works</th><th>Packing box ready</th><th>Ready by</th><th></th></tr></thead>
                <tbody>@forelse ($serials as $s)
                    <tr wire:key="b-{{ $s->serial_no }}"><td class="strong">{{ $s->serial_no }}</td><td>{{ $s->tag_no }}</td><td>{{ $d($s->exworks_date) }}</td><td>{{ $d($s->ready_on) }}</td><td>{{ $s->ready_by }}</td>
                        <td class="num">@if (! $ro)<button type="button" class="btn btn-sm btn-edit" wire:click="pick('{{ $s->serial_no }}')" title="Enter"><i class="fa-solid fa-pen-to-square"></i></button>@endif</td></tr>
                @empty<tr><td colspan="6" class="muted">{{ $mode === 'new' ? 'No valve serials waiting for a packing box on this work order.' : 'No packing box details on this work order.' }}</td></tr>@endforelse</tbody>
            </table></div>
        @endif
    </div>

    @if ($serial !== '' && ! $ro)
        <datalist id="box-emps">@foreach ($employees as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</datalist>
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-box-open"></i>{{ $serial }}</h2><button type="button" class="btn btn-sm btn-outline" wire:click="$set('serial', '')"><i class="fa-solid fa-xmark"></i> Close</button></div>
            <div class="card-body">
                @error('serial')<div class="alert alert-danger">{{ $message }}</div>@enderror
                <div class="fgrid">
                    <div class="form-group" style="align-self:end"><label class="form-check"><input type="checkbox" wire:model.live="ready"> <span>Packing box ready</span></label>@error('ready')<span class="error">{{ $message }}</span>@enderror
                        @if (! $ready && $mode === 'modify')<span class="muted">Saving takes the packing box ready mark off.</span>@endif</div>
                    <div class="form-group"><label>Ready by (employee code)</label><input type="text" class="form-control" list="box-emps" wire:model="readyBy" @disabled(! $ready)>@error('ready_by')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Date</label><input type="date" class="form-control" wire:model="readyOn" @disabled(! $ready)>@error('ready_on')<span class="error">{{ $message }}</span>@enderror</div>
                </div>
            </div>
            @can('assembly.packing-box')<div class="card-footer"><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>@endcan
        </div>
    @endif
</div>

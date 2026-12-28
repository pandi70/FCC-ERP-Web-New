@php $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : ''; $ro = $mode === 'view'; @endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-gears"></i>Assembly WIP details</h2>
            <div class="toolbar" x-data="{ w: @js($wo) }">
                <select class="form-control" wire:model.live="mode" aria-label="Mode"><option value="new">New</option><option value="modify">Modify</option><option value="view">View</option></select>
                <input type="text" class="form-control" x-model="w" placeholder="WO number" aria-label="WO number" @keydown.enter="$wire.openWo(w)">
                <button type="button" class="btn btn-outline" @click="$wire.openWo(w)"><i class="fa-solid fa-magnifying-glass"></i> Open</button>
            </div></div>
        @error('wo')<div class="card-body"><span class="error">{{ $message }}</span></div>@enderror
        @if ($wo !== '')
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Serial number</th><th>Tag</th><th>Ex-works</th><th>Receipt</th><th>Technician</th><th>Actuator painting</th><th>Valve painting</th><th>Primer</th><th>Valve calibrated</th><th>Remarks</th><th></th></tr></thead>
                <tbody>@forelse ($serials as $s)
                    <tr wire:key="w-{{ $s->serial_no }}"><td class="strong">{{ $s->serial_no }}</td><td>{{ $s->tag_no }}</td><td>{{ $d($s->exworks_date) }}</td><td>{{ $d($s->receipt_on) }}</td><td>{{ $s->technician_by }}</td>
                        <td>{{ $s->act_paint_na ? 'NA' : $d($s->act_paint_on) }}</td><td>{{ $s->valve_paint_na ? 'NA' : $d($s->valve_paint_on) }}</td><td>{{ $d($s->valve_primer_on) }}</td><td>{{ $d($s->valve_calibration_on) }}</td><td>{{ $s->remarks }}</td>
                        <td class="num"><button type="button" class="btn btn-sm btn-edit" wire:click="pick('{{ $s->serial_no }}')" title="{{ $ro ? 'View' : 'Enter' }}"><i class="fa-solid {{ $ro ? 'fa-eye' : 'fa-pen-to-square' }}"></i></button></td></tr>
                @empty<tr><td colspan="11" class="muted">{{ $mode === 'new' ? 'No valve serials waiting for WIP details on this work order.' : 'No WIP details on this work order.' }}</td></tr>@endforelse</tbody>
            </table></div>
        @endif
    </div>

    @if ($serial !== '')
        <datalist id="wip-emps">@foreach ($employees as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</datalist>
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-gear"></i>{{ $serial }} @if ($completed)<span class="badge badge-green">Assembly completed {{ $completed->format('d-m-Y') }}</span>@endif @if ($boxReady)<span class="badge badge-blue">Packing box ready {{ $d($boxReady) }}</span>@endif</h2>
                <button type="button" class="btn btn-sm btn-outline" wire:click="$set('serial', '')"><i class="fa-solid fa-xmark"></i> Close</button></div>
            <div class="card-body">
                @error('serial')<div class="alert alert-danger">{{ $message }}</div>@enderror
                <fieldset @disabled($ro) style="border:0;padding:0;margin:0">
                <div class="table-wrap"><table class="list">
                    <thead><tr><th>Stage</th><th>Not applicable</th><th>Employee code</th><th>Date</th></tr></thead>
                    <tbody>
                        <tr><td><label class="form-check"><input type="checkbox" wire:model="form.receipt"> <span>Assembly receipt</span></label></td><td></td><td></td>
                            <td><input type="date" class="form-control" wire:model="form.receipt_on" aria-label="Receipt date">@error('receipt_on')<span class="error">{{ $message }}</span>@enderror</td></tr>
                        <tr><td>Technician allocated</td><td></td>
                            <td><input type="text" class="form-control" list="wip-emps" wire:model="form.technician_by" aria-label="Technician allocated by">@error('technician_by')<span class="error">{{ $message }}</span>@enderror</td>
                            <td><input type="date" class="form-control" wire:model="form.technician_on" aria-label="Technician allocated date">@error('technician_on')<span class="error">{{ $message }}</span>@enderror</td></tr>
                        @foreach (['act_paint' => 'Actuator painting', 'valve_paint' => 'Valve painting'] as $p => $label)
                            <tr wire:key="p-{{ $p }}"><td>{{ $label }}</td><td><input type="checkbox" wire:model.live="form.{{ $p }}_na" aria-label="{{ $label }} not applicable"></td>
                                <td><input type="text" class="form-control" list="wip-emps" wire:model="form.{{ $p }}_by" @disabled($form[$p.'_na'] ?? false) aria-label="{{ $label }} by">@error($p.'_by')<span class="error">{{ $message }}</span>@enderror</td>
                                <td><input type="date" class="form-control" wire:model="form.{{ $p }}_on" @disabled($form[$p.'_na'] ?? false) aria-label="{{ $label }} date">@error($p.'_on')<span class="error">{{ $message }}</span>@enderror</td></tr>
                        @endforeach
                        <tr><td>Valve primer</td><td></td>
                            <td><select class="form-control" wire:model="form.valve_primer_id" aria-label="Valve primer"><option value="">-</option>@foreach ($primers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>@error('valve_primer_id')<span class="error">{{ $message }}</span>@enderror</td>
                            <td><input type="date" class="form-control" wire:model="form.valve_primer_on" aria-label="Valve primer date">@error('valve_primer_on')<span class="error">{{ $message }}</span>@enderror</td></tr>
                    </tbody>
                </table></div>
                <div class="form-group" style="margin-top:10px"><label>Remarks</label><input type="text" class="form-control" wire:model="form.remarks" maxlength="300"></div>
                </fieldset>
                @if ($old)
                    <p class="muted" style="margin-top:10px">From the desktop: @foreach ($old as $k => $v){{ $k }} {{ $v }}@if (! $loop->last) · @endif @endforeach</p>
                @endif
                <p class="muted" style="margin-top:6px">Hydro, valve and actuator assembly, accessories and calibration are entered on the running card.</p>
            </div>
            @if (! $ro)@can('assembly.wip')<div class="card-footer"><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>@endcan @endif
        </div>
    @endif
</div>

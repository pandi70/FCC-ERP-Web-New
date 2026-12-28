@php $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : ''; @endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-certificate"></i>Valve test certificate</h2>
            <div class="toolbar" x-data="{ w: @js($wo) }">
                <input type="text" class="form-control" x-model="w" placeholder="WO number" aria-label="WO number" @keydown.enter="$wire.openWo(w)">
                <button type="button" class="btn btn-outline" @click="$wire.openWo(w)"><i class="fa-solid fa-magnifying-glass"></i> Open</button>
                @if ($wo !== '')<button type="button" class="btn btn-outline" wire:click="$set('wo', '')"><i class="fa-solid fa-list"></i> All certificates</button>@endif
            </div></div>
        @error('wo')<div class="card-body"><span class="error">{{ $message }}</span></div>@enderror
        @error('serial')<div class="card-body"><div class="alert alert-danger">{{ $message }}</div></div>@enderror

        @if ($wo === '')
            <div class="card-body"><input type="text" class="form-control" wire:model.live.debounce.400ms="search" placeholder="Search WO, serial or VTC number" aria-label="Search"></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>VTC reference no</th><th>Date</th><th>WO number</th><th>Serial number</th><th>Running card</th><th></th></tr></thead>
                <tbody>@forelse ($list as $v)
                    <tr wire:key="v-{{ $v->id }}"><td class="strong">{{ $v->vtc_no }}</td><td>{{ $d($v->vtc_date) }}</td><td>{{ $v->wo_no }}</td><td>{{ $v->serial_no }}</td><td>{{ $v->card_no }}</td>
                        <td class="num"><a class="btn btn-sm btn-outline" href="{{ route('assembly.vtc.print', $v->serial_no) }}" target="_blank" title="Print"><i class="fa-solid fa-print"></i></a>
                            <button type="button" class="btn btn-sm btn-edit" wire:click="pick('{{ $v->serial_no }}')" title="Open"><i class="fa-solid fa-pen-to-square"></i></button></td></tr>
                @empty<tr><td colspan="6" class="muted">No valve test certificates yet. Open a work order to make one.</td></tr>@endforelse</tbody>
            </table></div>
        @else
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Serial number</th><th>Tag</th><th>Running card</th><th>Valve calibrated</th><th>VTC reference no</th><th></th></tr></thead>
                <tbody>@forelse ($serials as $s)
                    <tr wire:key="s-{{ $s->serial_no }}"><td class="strong">{{ $s->serial_no }}</td><td>{{ $s->tag_no }}</td><td>{{ $s->card_no }}</td><td>{{ $d($s->valve_calibration_on) }}</td><td>{{ $s->vtc_no }}</td>
                        <td class="num">@if ($s->vtc_no)
                                <a class="btn btn-sm btn-outline" href="{{ route('assembly.vtc.print', $s->serial_no) }}" target="_blank" title="Print"><i class="fa-solid fa-print"></i></a>
                                <button type="button" class="btn btn-sm btn-edit" wire:click="pick('{{ $s->serial_no }}')" title="Open"><i class="fa-solid fa-pen-to-square"></i></button>
                            @else @can('assembly.vtc')<button type="button" class="btn btn-sm btn-primary" wire:click="make('{{ $s->serial_no }}')"><i class="fa-solid fa-plus"></i> Make VTC</button>@endcan @endif</td></tr>
                @empty<tr><td colspan="6" class="muted">No valve serial on this work order has a running card yet.</td></tr>@endforelse</tbody>
            </table></div>
        @endif
    </div>

    @if ($serial !== '' && $current)
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-list-check"></i>{{ $current->vtc_no }} <span class="badge badge-blue">{{ $serial }}</span></h2>
                <div class="toolbar"><a class="btn btn-sm btn-outline" href="{{ route('assembly.running-card.print', $serial) }}" target="_blank"><i class="fa-solid fa-print"></i> Running card</a>
                    <a class="btn btn-sm btn-outline" href="{{ route('assembly.vtc.print', $serial) }}" target="_blank"><i class="fa-solid fa-print"></i> Certificate</a>
                    <button type="button" class="btn btn-sm btn-outline" wire:click="$set('serial', '')"><i class="fa-solid fa-xmark"></i> Close</button></div></div>
            <div class="card-body">
                <p class="muted" style="margin-bottom:8px">Test values come from the running card {{ $current->card_no }}; change them there.</p>
                <div class="table-wrap"><table class="list">
                    <thead><tr><th>Additional inspection / testing</th><th>Reference document</th><th>Result</th></tr></thead>
                    <tbody>@foreach ($checkNames as $k => $label)
                        <tr wire:key="ck-{{ $k }}"><td>{{ $label }}</td><td><input type="text" class="form-control" wire:model="checks.{{ $k }}.ref_doc" maxlength="100" aria-label="{{ $label }} reference document"></td>
                            <td><input type="text" class="form-control" wire:model="checks.{{ $k }}.result" maxlength="100" aria-label="{{ $label }} result"></td></tr>
                    @endforeach</tbody>
                </table></div>
            </div>
            @can('assembly.vtc')<div class="card-footer"><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>@endcan
        </div>
    @endif
</div>

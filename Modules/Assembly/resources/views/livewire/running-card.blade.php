@php $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : ''; @endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if ($serial === '')
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-id-card"></i>Assembly running card</h2>
            <div class="toolbar" x-data="{ w: @js($wo) }">
                <input type="text" class="form-control" x-model="w" placeholder="WO number" aria-label="WO number" @keydown.enter="$wire.openWo(w)">
                <button type="button" class="btn btn-outline" @click="$wire.openWo(w)"><i class="fa-solid fa-magnifying-glass"></i> Open</button>
                @if ($wo !== '' || $adding)<button type="button" class="btn btn-outline" wire:click="closeList"><i class="fa-solid fa-list"></i> All cards</button>@endif
                @can('assembly.running-card')@if (! $adding || $wo !== '')<button type="button" class="btn btn-primary" wire:click="newCard"><i class="fa-solid fa-plus"></i> New card</button>@endif @endcan
            </div></div>
        @error('wo')<div class="card-body"><span class="error">{{ $message }}</span></div>@enderror

        @if ($wo === '' && $adding)
            <div class="card-body"><p class="muted" style="margin:0 0 8px">New running card: choose the work order, then the valve serial. Only orders with valve serials still without a card are listed.</p>
                <input type="text" class="form-control" wire:model.live.debounce.400ms="search" placeholder="Search WO, serial, project or customer" aria-label="Search work orders"></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>WO number</th><th>Customer</th><th>Project</th><th class="num">Serials without card</th><th></th></tr></thead>
                <tbody>@forelse ($pendingWos as $w)
                    <tr wire:key="pw-{{ $w->wo_no }}"><td class="strong">{{ $w->wo_no }}</td><td>{{ $w->customer }}</td><td>{{ $w->project }}</td><td class="num">{{ $w->pending }}</td>
                        <td class="num"><button type="button" class="btn btn-sm btn-primary" wire:click="openWo('{{ $w->wo_no }}')"><i class="fa-solid fa-plus"></i> Choose</button></td></tr>
                @empty<tr><td colspan="5" class="muted">No work order has a valve serial without a running card{{ $search !== '' ? ' for this search' : '' }}. Serials come from MRP after the BOM is released.</td></tr>@endforelse</tbody>
            </table></div>
        @elseif ($wo === '')
            <div class="card-body"><input type="text" class="form-control" wire:model.live.debounce.400ms="search" placeholder="Search WO, serial or card number" aria-label="Search"></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Card no</th><th>Date</th><th>WO number</th><th>Serial number</th><th>Valve calibrated</th><th></th></tr></thead>
                <tbody>@forelse ($cards as $c)
                    <tr wire:key="c-{{ $c->id }}"><td class="strong">{{ $c->card_no }}</td><td>{{ $d($c->card_date) }}</td><td>{{ $c->wo_no }}</td><td>{{ $c->serial_no }}</td><td>{{ $d($c->valve_calibration_on) }}</td>
                        <td class="num"><button type="button" class="btn btn-sm btn-edit" wire:click="pick('{{ $c->serial_no }}')" title="Open"><i class="fa-solid fa-pen-to-square"></i></button></td></tr>
                @empty<tr><td colspan="6" class="muted">No running cards yet. Click <strong>New card</strong> to start one.</td></tr>@endforelse</tbody>
            </table></div>
        @else
            <div class="card-body"><h3 style="margin:0 0 6px">{{ $wo }}: valve serials without a card</h3>@error('serial')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Serial number</th><th>Tag</th><th></th></tr></thead>
                <tbody>@forelse ($newSerials as $s)
                    <tr wire:key="ns-{{ $s->serial_no }}"><td class="strong">{{ $s->serial_no }}</td><td>{{ $s->tag_no }}</td>
                        <td class="num">@can('assembly.running-card')<button type="button" class="btn btn-sm btn-primary" wire:click="pick('{{ $s->serial_no }}')"><i class="fa-solid fa-plus"></i> Create card</button>@endcan</td></tr>
                @empty<tr><td colspan="3" class="muted">All valve serials of this order have a card.</td></tr>@endforelse</tbody>
            </table></div>
            @if ($cardSerials->isNotEmpty())<div class="card-body"><h3 style="margin:0">Cards already made</h3></div>@endif
            @if ($cardSerials->isNotEmpty())
                <div class="table-wrap"><table class="list">
                    <thead><tr><th>Card no</th><th>Date</th><th>Serial number</th><th>Tag</th><th>Valve calibrated</th><th></th></tr></thead>
                    <tbody>@foreach ($cardSerials as $s)
                        <tr wire:key="cs-{{ $s->serial_no }}"><td class="strong">{{ $s->card_no }}</td><td>{{ $d($s->card_date) }}</td><td>{{ $s->serial_no }}</td><td>{{ $s->tag_no }}</td><td>{{ $d($s->valve_calibration_on) }}</td>
                            <td class="num"><button type="button" class="btn btn-sm btn-edit" wire:click="pick('{{ $s->serial_no }}')" title="Open"><i class="fa-solid fa-pen-to-square"></i></button></td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        @endif
    </div>
    @endif

    @if ($serial !== '')
        @php $floorRows = fn ($grid, $k) => \Modules\Assembly\Services\FloorService::rows($grid, $data[$k] ?? []); $floorCols = fn ($grid) => \Modules\Assembly\Services\FloorService::cols($grid); @endphp
        <datalist id="rc-emps">@foreach ($employees as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</datalist>
        <datalist id="rc-parts">@foreach ($parts as $p)<option value="{{ $p->part_number }}">{{ $p->issued ? 'Issued' : 'Part master' }}{{ $p->mat_code ? ' · '.$p->mat_code : '' }} · {{ \Illuminate\Support\Str::limit((string) $p->description, 60) }}</option>@endforeach</datalist>
        <div class="card" wire:key="rc-{{ $serial }}" x-data="{ tab: 'valve' }" x-init="window.scrollTo({ top: 0 })">
            <div class="card-header"><h2><i class="fa-solid fa-screwdriver-wrench"></i>{{ $serial }} @if ($card)<span class="badge badge-blue">Card {{ $card->card_no }} of {{ $d($card->card_date) }}</span>@else<span class="badge badge-green">New card: numbered on save</span>@endif</h2>
                <button type="button" class="btn btn-sm btn-outline" wire:click="$set('serial', '')"><i class="fa-solid fa-xmark"></i> Close</button></div>
            <div class="card-body">
                <div class="toolbar" style="flex-wrap:wrap;margin-bottom:12px">
                    <button type="button" class="btn btn-sm" x-on:click="tab = 'valve'" :class="tab === 'valve' ? 'btn-accent' : 'btn-outline'">Valve details</button>
                    @foreach ($tabs as $k => $t)@continue(! empty($t['on_valve']))<button type="button" class="btn btn-sm" x-on:click="tab = '{{ $k }}'" :class="tab === '{{ $k }}' ? 'btn-accent' : 'btn-outline'">{{ $t['title'] }}</button>@endforeach
                </div>
                @if ($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> Running card not saved: {{ $errors->first() }}</div>@endif

                <div x-show="tab === 'valve'">
                    @if ($valve === [])<p class="muted">No spec sheet values for this serial.</p>@else
                        <div class="fgrid">@foreach ($valve as $label => $value)<div class="form-group"><label>{{ $label }}</label><input type="text" class="form-control" value="{{ $value }}" disabled></div>@endforeach</div>
                    @endif
                    @foreach ($tabs as $k => $t)@continue(empty($t['on_valve']))
                        <h3 style="margin:12px 0 6px">{{ $t['title'] }}</h3>
                        <div class="fgrid">@foreach ($t['f'] as $f => $label)
                            <div class="form-group"><label>{{ $label }}</label><input type="text" class="form-control" wire:model="data.{{ $k }}.f.{{ $f }}" maxlength="100">@error("{$k}.f.{$f}")<span class="error">{{ $message }}</span>@enderror</div>
                        @endforeach</div>
                    @endforeach
                </div>

                @foreach ($tabs as $k => $t)@continue(! empty($t['on_valve']))
                    <div x-show="tab === '{{ $k }}'" x-cloak wire:key="tab-{{ $k }}">
                        @if (! empty($t['f']))
                            <div class="fgrid">@foreach ($t['f'] as $f => $label)
                                <div class="form-group"><label>{{ $label }}</label>
                                    @if (isset($t['choices'][$f]))
                                        <select class="form-control" wire:model.live="data.{{ $k }}.f.{{ $f }}"><option value="">Not set</option>@foreach ($t['choices'][$f] as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach</select>
                                    @elseif (in_array($f, $t['emp'] ?? [], true))
                                        <input type="text" class="form-control" list="rc-emps" wire:model="data.{{ $k }}.f.{{ $f }}" placeholder="Employee code">
                                    @else
                                        <input type="text" class="form-control" wire:model="data.{{ $k }}.f.{{ $f }}" maxlength="100">
                                    @endif
                                    @error("{$k}.f.{$f}")<span class="error">{{ $message }}</span>@enderror</div>
                            @endforeach</div>
                        @endif
                        @foreach ($t['g'] ?? [] as $g => $grid)
                            <h3 style="margin:12px 0 6px">{{ $grid['title'] }}</h3>
                            @if (isset($grid['names']) && ($data[$k]['f'][$grid['names']['field']] ?? '') === '')<p class="muted">Choose the valve type to see its components.</p>@endif
                            <div class="table-wrap"><table class="list">
                                <thead><tr><th></th>@foreach ($floorCols($grid) as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                                <tbody>@foreach ($floorRows($grid, $k) as $r => $rowLabel)
                                    <tr wire:key="r-{{ $k }}-{{ $g }}-{{ $r }}"><td class="strong">{{ $rowLabel }}</td>@foreach ($floorCols($grid) as $c => $colLabel)<td>
                                        @if ($c === 'part' && $k === 'material')
                                            <input type="text" class="form-control" list="rc-parts" wire:model.live.debounce.500ms="data.{{ $k }}.g.{{ $g }}.{{ $r }}.{{ $c }}" maxlength="50" aria-label="{{ $rowLabel }} {{ $colLabel }}" placeholder="Pick or type">
                                        @else
                                            <input type="text" class="form-control" wire:model="data.{{ $k }}.g.{{ $g }}.{{ $r }}.{{ $c }}" maxlength="50" aria-label="{{ $rowLabel }} {{ $colLabel }}">
                                        @endif</td>@endforeach</tr>
                                @endforeach</tbody>
                            </table></div>
                        @endforeach
                        @if (isset($t['x']))
                            @php $extra = $data[$k]['x'] ?? []; @endphp
                            <h3 style="margin:12px 0 6px">{{ $t['x']['title'] }} ({{ count($extra) }} of {{ $t['x']['max'] }})</h3>
                            <p class="muted">Add a row, enter the component, then pick the part: parts issued to this serial are listed first; type 3 letters to search the part master.</p>
                            @if ($extra !== [])
                                <div class="table-wrap"><table class="list">
                                    <thead><tr>@foreach ($t['x']['cols'] as $label)<th>{{ $label }}</th>@endforeach<th></th></tr></thead>
                                    <tbody>@foreach ($extra as $i => $row)
                                        <tr wire:key="x-{{ $k }}-{{ $i }}">@foreach ($t['x']['cols'] as $c => $label)<td>
                                            @if ($c === 'part')
                                                <input type="text" class="form-control" list="rc-parts" wire:model.live.debounce.500ms="data.{{ $k }}.x.{{ $i }}.{{ $c }}" maxlength="100" aria-label="Additional {{ $i + 1 }} {{ $label }}" placeholder="Pick or type">
                                            @else
                                                <input type="text" class="form-control" wire:model="data.{{ $k }}.x.{{ $i }}.{{ $c }}" maxlength="100" aria-label="Additional {{ $i + 1 }} {{ $label }}">
                                            @endif
                                            @error("{$k}.x.{$i}.{$c}")<span class="error">{{ $message }}</span>@enderror</td>@endforeach
                                            <td class="num"><button type="button" class="btn btn-sm btn-outline" wire:click="removeRow('{{ $k }}', {{ $i }})" title="Remove row" aria-label="Remove row {{ $i + 1 }}"><i class="fa-solid fa-trash"></i></button></td></tr>
                                    @endforeach</tbody>
                                </table></div>
                            @endif
                            @error("{$k}.x")<span class="error">{{ $message }}</span>@enderror
                            @if (count($extra) < $t['x']['max'])<button type="button" class="btn btn-sm btn-outline" style="margin-top:8px" wire:click="addRow('{{ $k }}')"><i class="fa-solid fa-plus"></i> Add row</button>@endif
                        @endif
                        @if (! empty($t['s']))
                            <h3 style="margin:12px 0 6px">{{ $t['s_title'] ?? 'Done by' }}</h3>
                            <div class="table-wrap"><table class="list">
                                <thead><tr><th>Step</th><th>Employee code</th><th>Date</th></tr></thead>
                                <tbody>@foreach ($t['s'] as $s => $label)
                                    <tr><td>{{ $label }}</td>
                                        <td><input type="text" class="form-control" list="rc-emps" wire:model="data.{{ $k }}.s.{{ $s }}.by" aria-label="{{ $label }}">@error("{$k}.s.{$s}.by")<span class="error">{{ $message }}</span>@enderror</td>
                                        <td><input type="date" class="form-control" wire:model="data.{{ $k }}.s.{{ $s }}.on" aria-label="{{ $label }} date">@error("{$k}.s.{$s}.on")<span class="error">{{ $message }}</span>@enderror</td></tr>
                                @endforeach</tbody>
                            </table></div>
                        @endif
                    </div>
                @endforeach
            </div>
            @can('assembly.running-card')<div class="card-footer"><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save running card</button></div>@endcan
        </div>
    @endif
</div>

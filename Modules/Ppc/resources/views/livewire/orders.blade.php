<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @can('ppc.order')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clipboard-list"></i>New Production Order</h2></div>
            <div class="card-body">
                @foreach (['serials', 'lines'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
                <div class="fgrid">
                    <div class="form-group"><label>AO type *</label>
                        <select class="form-control" wire:model.live="type" @disabled($band !== '')><option value="">Choose</option>@foreach ($types as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select></div>
                    @if ($type !== '' && $wo === '')
                        <div class="form-group"><label>Work order</label><input type="text" class="form-control" wire:model.live.debounce.300ms="woTerm" placeholder="Part of the number"></div>
                    @elseif ($wo !== '')
                        <div class="form-group"><label>Work order</label><div class="toolbar"><strong>{{ $wo }}</strong>@if ($band === '')<button type="button" class="btn-link" wire:click="$set('wo', '')">Change</button>@endif</div></div>
                    @endif
                    @if ($stdOptions !== [] && $wo !== '')
                        <div class="form-group"><label>Size (special actuator or accessories)</label>
                            <select class="form-control" wire:model="stdCol" @disabled($band !== '')><option value="">Standard actuator</option>@foreach ($stdOptions as $c)<option value="{{ $c }}">{{ str_replace('_', ' ', $c) }}</option>@endforeach</select>
                            @error('stdCol')<span class="error">{{ $message }}</span>@enderror</div>
                    @endif
                    @if ($sizes !== [] && $band === '')
                        <div class="form-group"><label>Valve size</label>
                            <select class="form-control" wire:model.live="sizeFilter"><option value="">All</option>@foreach ($sizes as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach</select></div>
                    @endif
                </div>
                @if ($type !== '' && $wo === '')
                    @forelse ($workOrders as $w)
                        <button type="button" class="btn btn-sm btn-outline" style="margin:0 6px 6px 0" wire:click="chooseWo('{{ $w }}')">{{ $w }}</button>
                    @empty
                        <p class="muted">No work order is waiting for this order type.</p>
                    @endforelse
                @endif
            </div>
            @if ($wo !== '' && $band === '')
                <div class="table-wrap"><table class="list">
                    <thead><tr><th></th><th>Serial number</th><th>Tag</th><th class="num">Valve size</th></tr></thead>
                    <tbody>
                    @forelse ($serials as $i => $s)
                        @if ($sizeFilter === '' || $sizeFilter === $s['size'])
                            <tr wire:key="sn-{{ $i }}"><td><input type="checkbox" wire:model="picked.{{ $i }}" aria-label="Pick {{ $s['serial_no'] }}"></td><td class="strong">{{ $s['serial_no'] }}</td><td>{{ $s['tag_no'] }}</td><td class="num">{{ $s['size'] ?? 'Not known' }}</td></tr>
                        @endif
                    @empty
                        <tr><td colspan="4"><div class="empty-state">No serial is waiting for this order type.</div></td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                <div class="card-footer"><button type="button" class="btn btn-primary" wire:click="freeze"><i class="fa-solid fa-check"></i> Validate serials</button></div>
            @endif
            @if ($band !== '')
                <div class="table-wrap"><table class="list">
                    <thead><tr><th>Seq</th><th>Task code</th><th>Task description</th><th>Variant</th><th>Reference document</th><th>Lead days</th><th>Witness</th><th></th></tr></thead>
                    <tbody>@foreach ($lines as $i => $l)
                        <tr wire:key="ln-{{ $l['code'] }}"><td>{{ ($i + 1) * 10 }}</td><td class="strong">{{ $l['code'] }}</td><td>{{ $l['description'] }}</td><td>{{ $l['variant'] }}</td><td>{{ $l['ref_docs'] }}</td>
                            <td><input type="number" step="0.5" min="0" class="form-control" style="max-width:90px" wire:model.live.debounce.400ms="lines.{{ $i }}.lead_days" aria-label="Lead days of {{ $l['code'] }}">@error("lines.{$i}.lead_days")<span class="error">{{ $message }}</span>@enderror</td>
                            <td><select class="form-control" style="max-width:80px" wire:model="lines.{{ $i }}.witness" aria-label="Witness of {{ $l['code'] }}">@foreach (config('fcc_ppc.witness') as $w)<option>{{ $w }}</option>@endforeach</select></td>
                            <td class="num"><button type="button" class="btn-link" wire:click="moveLine({{ $i }}, -1)" aria-label="Move up"><i class="fa-solid fa-arrow-up"></i></button> <button type="button" class="btn-link" wire:click="moveLine({{ $i }}, 1)" aria-label="Move down"><i class="fa-solid fa-arrow-down"></i></button> <button type="button" class="btn-link" wire:click="removeLine({{ $i }})" aria-label="Remove {{ $l['code'] }}"><i class="fa-solid fa-xmark"></i></button></td></tr>
                    @endforeach</tbody>
                    <tfoot><tr><td colspan="5" class="strong">Total lead days</td><td class="strong">{{ $total }}</td><td colspan="2"></td></tr></tfoot>
                </table></div>
                <div class="card-body">
                    <div class="toolbar" style="margin-bottom:10px"><input type="text" class="form-control" style="max-width:260px" wire:model="activityTerm" wire:keydown.enter="findActivities" placeholder="Code or description"><button type="button" class="btn btn-outline" wire:click="findActivities"><i class="fa-solid fa-magnifying-glass"></i> Find more steps</button></div>
                    @if ($extra !== [])
                        <div class="table-wrap"><table class="list"><tbody>@foreach ($extra as $i => $a)
                            <tr wire:key="ex-{{ $a['code'] }}"><td><input type="checkbox" wire:model="extraPicked.{{ $i }}" aria-label="Add {{ $a['code'] }}"></td><td class="strong">{{ $a['code'] }}</td><td>{{ $a['description'] }}</td><td>{{ $a['variant'] }}</td><td class="num">{{ $a['lead_days'] }}</td></tr>
                        @endforeach</tbody></table></div>
                        <button type="button" class="btn btn-outline" style="margin-top:8px" wire:click="addActivities"><i class="fa-solid fa-plus"></i> Add picked steps</button>
                    @endif
                    <div class="form-group" style="margin-top:12px"><label>Notes</label><textarea class="form-control" rows="2" wire:model="notes"></textarea></div>
                </div>
                <div class="card-footer"><div class="toolbar"><button type="button" class="btn btn-outline" wire:click="unfreeze">Back to serials</button><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Raise order</button></div></div>
            @endif
        </div>
    @endcan

    <div class="card" style="margin-top:14px">
        <div class="card-header"><h2><i class="fa-solid fa-clipboard-list"></i>Production Orders ({{ number_format($list->total()) }})</h2>
            <div class="toolbar">
                <select class="form-control" wire:model.live="fType" aria-label="AO type"><option value="">All types</option>@foreach ($types as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>
                <select class="form-control" wire:model.live="fStatus" aria-label="AO status"><option value="">All status</option>@foreach ($statuses as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="fTerm" placeholder="AO, WO or serial"></div>
            </div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>AO number</th><th>Type</th><th>Date</th><th>WO number</th><th>Serial number</th><th class="num">Total lead days</th><th>Raised by</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $o)
                <tr wire:key="ao-{{ $o->id }}"><td class="strong">{{ $o->ao_no }}</td><td>{{ $types[$o->ao_type] ?? '' }}</td><td>{{ \Illuminate\Support\Carbon::parse($o->ao_date)->format('d-m-Y') }}</td><td>{{ $o->wo_no }}</td><td>{{ $o->serial_no }}</td><td class="num">{{ (float) $o->total_lead_days }}</td><td>{{ $o->raised_by_code }}</td><td>{{ $statuses[$o->status] ?? '' }}</td>
                    <td><a href="{{ route('ppc.orders.print', $o->id) }}" target="_blank" class="btn-link"><i class="fa-solid fa-print"></i> Print</a></td></tr>
            @empty
                <tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-clipboard-list"></i>No production orders yet.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if ($list->hasPages())<div class="pager">{{ $list->links('partials.pager') }}</div>@endif
    </div>
</div>

@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $badge = ['draft' => 'badge-gray', 'checking' => 'badge-yellow', 'released' => 'badge-blue', 'live' => 'badge-green', 'superseded' => 'badge-gray', 'cancelled' => 'badge-red'][$b->stage] ?? 'badge-gray';
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
@endphp
<div>
    <div class="toolbar" style="margin-bottom:14px;justify-content:space-between">
        <a href="{{ route('bom.assembly.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar">
            @if ($b->stage === 'draft')
                @can('bom.assembly.create')<button type="button" class="btn btn-primary btn-sm" wire:click="issue"><i class="fa-solid fa-paper-plane"></i> Issue for checking</button>@endcan
            @elseif ($b->stage === 'checking')
                @can('bom.assembly.check')<button type="button" class="btn btn-primary btn-sm" wire:click="release"><i class="fa-solid fa-check"></i> Release for manufacturing</button>@endcan
            @endif
            @can('bom.assembly.create')
                @if (in_array($b->stage, ['draft', 'checking', 'released', 'live'], true) && ! $b->held_at)
                    <button type="button" class="btn btn-outline btn-sm" wire:click="hold" wire:confirm="Hold serial {{ $b->serial_no }} for the manufacturing process? It can only go on through a Type B amendment."><i class="fa-solid fa-hand"></i> Hold</button>
                @endif
                @if ($b->stage === 'live' || $b->held_at)
                    <button type="button" class="btn btn-outline btn-sm" @click="$dispatch('open-amend')"><i class="fa-solid fa-code-branch"></i> Amend</button>
                @endif
            @endcan
            <a href="{{ route('bom.assembly.print', $b->bom_no) }}" target="_blank" class="btn btn-outline btn-sm"><i class="fa-solid fa-print"></i> Print</a>
        </div>
    </div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['bom', 'spare'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @if ($b->held_at)<div class="alert alert-danger"><i class="fa-solid fa-hand"></i> On hold for the manufacturing process since {{ $date($b->held_at) }} by {{ $b->held_by_code }}. No Assembly Order can be raised. Amend under Type B to go on.</div>@endif
    @if ($b->stage === 'draft' && $b->return_reason)<div class="alert alert-danger"><i class="fa-solid fa-rotate-left"></i> Returned: {{ $b->return_reason }}</div>@endif

    <div class="welcome-banner">
        <div>
            <h2 class="wb-title">{{ $b->bom_no }} &middot; {{ $b->serial_no }}</h2>
            <p class="wb-sub">WO {{ $b->wo_no }}@if ($b->tag_no) &middot; Tag {{ $b->tag_no }}@endif &middot; BOM date {{ $date($b->bom_date) }} &middot; by {{ $b->created_by_code }}@if ($b->spare) &middot; Spare BOM @endif @if ($b->old_bom_no) &middot; amends {{ $b->old_bom_no }}@endif @if ($b->amend_type) &middot; Type {{ $b->amend_type }}@if ($b->amend_category) ({{ $categories[$b->amend_category] ?? $b->amend_category }})@endif @endif</p>
            @if ($b->released_at)<p class="wb-sub">Released by {{ $b->released_by_code }} on {{ $date($b->released_at) }}@if ($b->planned_at) &middot; For indent by {{ $b->planned_by }} on {{ $date($b->planned_at) }}@endif</p>@endif
        </div>
        <span class="badge {{ $badge }}">{{ $stages[$b->stage] ?? $b->stage }}</span>
    </div>

    @if ($b->stage === 'checking')
        @can('bom.assembly.check')
            <div class="card"><div class="card-body fgrid">
                <div class="form-group" style="grid-column:span 3"><label>Reason to return for correction</label><input type="text" class="form-control" maxlength="300" wire:model="reason">@error('reason')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-outline" wire:click="returnBom"><i class="fa-solid fa-rotate-left"></i> Return</button></div>
            </div></div>
        @endcan
    @elseif ($b->stage === 'released')
        @can('bom.assembly.plan')
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-calendar-check"></i>Release for indent</h2><span class="muted">Dates come from the released Manufacturing Schedule when there is one.</span></div>
                <div class="card-body fgrid">
                    <div class="form-group"><label>MS-4B assembly date *</label><input type="date" class="form-control" wire:model="assemblyDate">@error('assemblyDate')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>MS-6B ex-works date *</label><input type="date" class="form-control" wire:model="exWorksDate">@error('exWorksDate')<span class="error">{{ $message }}</span>@enderror @error('ex_works_date')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group" style="align-self:end"><button type="button" class="btn btn-primary" wire:click="releaseForIndent"><i class="fa-solid fa-paper-plane"></i> Release for indent</button></div>
                </div>
            </div>
        @endcan
    @endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list-check"></i>BOM progress and remarks</h2></div>
        <div class="card-body">
            <div class="toolbar" style="flex-wrap:wrap;margin-bottom:10px">
                @foreach ($progressLabels as $k => $label)
                    <label class="form-check"><input type="checkbox" wire:model="progress.{{ $k }}" @disabled($b->stage !== 'draft')> <span>{{ $label }}</span></label>
                @endforeach
                @if ($b->stage === 'draft')@can('bom.assembly.create')<button type="button" class="btn btn-sm btn-outline" wire:click="saveProgress">Save progress</button>@endcan @endif
            </div>
            <div class="fgrid">
                <div class="form-group" style="grid-column:span 3"><label>Remarks</label><input type="text" class="form-control" maxlength="500" wire:model="remarks" @disabled(in_array($b->stage, ['superseded', 'cancelled'], true))>@error('remarks')<span class="error">{{ $message }}</span>@enderror</div>
                @if (! in_array($b->stage, ['superseded', 'cancelled'], true))@can('bom.assembly.create')<div class="form-group" style="align-self:end"><button type="button" class="btn btn-outline" wire:click="saveRemarks">Update remarks</button></div>@endcan @endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Part numbers ({{ $lines->count() }})</h2></div>
        @if ($b->stage === 'draft')
            @can('bom.assembly.create')
                <div class="card-body">
                    <div class="fgrid">
                        <div class="form-group" style="grid-column:span 2"><label>Part number *</label>
                            @include('purchase::partials.combo', ['value' => '', 'by' => 'number', 'model' => 'line.part_number', 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number'])
                            @error('line.part_number')<span class="error">{{ $message }}</span>@enderror</div>
                        <div class="form-group"><label>Quantity *</label><input type="number" step="any" min="0" class="form-control" wire:model="line.qty">@error('line.qty')<span class="error">{{ $message }}</span>@enderror</div>
                        <div class="form-group"><label>Section</label><select class="form-control" wire:model="line.section"><option value="">—</option>@foreach ($sections as $k => $s)<option value="{{ $k }}">{{ $k }} - {{ $s }}</option>@endforeach</select></div>
                        <div class="form-group" style="align-self:end"><button type="button" class="btn btn-outline" wire:click="addLine"><i class="fa-solid fa-plus"></i> Add</button></div>
                    </div>
                </div>
            @endcan
        @endif
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th class="num">S.no</th><th>Sec.</th><th>Part number</th><th>Description</th><th>Unit</th><th class="num">Qty</th><th>Type</th><th>Tree / cluster</th><th class="num">Lead days</th><th></th></tr></thead>
                <tbody>
                @forelse ($lines as $l)
                    <tr wire:key="l{{ $l->id }}">
                        <td class="num">{{ $l->sno }}</td><td>{{ $l->section }}</td><td class="strong">{{ $l->part_number }}</td><td>{{ \Illuminate\Support\Str::limit(str_replace(["\r", "\n"], ' ', (string) $l->description), 60) }}@if ($l->approval_status && $l->approval_status !== 'approved') <span class="badge badge-yellow">Not approved</span>@endif</td>
                        <td>{{ $l->uom }}</td><td class="num">{{ $qty($l->qty) }}</td><td>{{ $l->part_type }}</td>
                        <td>{{ $l->part_name }}@if ($l->part_type === 'X') ({{ count($clusters[$l->part_name] ?? []) }} items)@endif</td><td class="num">{{ $l->lead_days ?: '' }}</td>
                        <td>@if ($b->stage === 'draft')@can('bom.assembly.create')<button type="button" class="btn btn-sm btn-danger" wire:click="removeLine({{ $l->id }})" title="Remove"><i class="fa-solid fa-xmark"></i></button>@endcan @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-list"></i>No part numbers yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($history->isNotEmpty())
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i>History</h2></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Date</th><th>Step</th><th>By</th><th>Note</th></tr></thead>
                <tbody>@foreach ($history as $h)<tr><td>{{ \Illuminate\Support\Carbon::parse($h->at)->format('d-m-Y H:i') }}</td><td>{{ ucfirst($h->event) }}</td><td>{{ $h->by_code }}</td><td>{{ $h->note }}</td></tr>@endforeach</tbody>
            </table></div>
        </div>
    @endif

    <div class="modal-backdrop" x-data="{ open: false }" x-show="open" x-cloak x-transition.opacity @open-amend.window="open = true" @keydown.escape.window="open = false" @click.self="open = false">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="amend-title">
            <div class="modal-header"><h2 id="amend-title"><i class="fa-solid fa-code-branch"></i> BOM Amendment</h2><button type="button" class="modal-close" @click="open = false" aria-label="Close"><i class="fa-solid fa-xmark"></i></button></div>
            <div class="modal-body">
                @foreach ($amendTypes as $k => $label)
                    @if (! ($k === 'A' && $b->held_at))
                        <label class="form-check" style="margin-bottom:8px"><input type="radio" value="{{ $k }}" wire:model="amendType"> <span>{{ $label }}</span></label>
                    @endif
                @endforeach
                @error('amend_type')<span class="error">{{ $message }}</span>@enderror
                <div class="form-group" style="margin-top:10px"><label>BOM amendment category *</label>
                    <select class="form-control" wire:model="amendCategory"><option value="">Choose</option>@foreach ($categories as $c => $n)<option value="{{ $c }}">{{ $n }}</option>@endforeach</select>
                    @error('amend_category')<span class="error">{{ $message }}</span>@enderror</div>
            </div>
            <div class="modal-footer"><span style="flex:1"></span><button type="button" class="btn btn-outline" @click="open = false">Cancel</button><button type="button" class="btn btn-primary" wire:click="amend">Apply</button></div>
        </div>
    </div>
</div>

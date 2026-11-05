@php
    $canEdit = Gate::allows('purchase.suppliers.manage');
@endphp
<div>
    <div class="toolbar" style="margin-bottom:14px">
        <button type="button" wire:click="$set('tab', 'suppliers')" @class(['btn btn-sm', 'btn-accent' => $tab === 'suppliers', 'btn-outline' => $tab !== 'suppliers'])><i class="fa-solid fa-truck-field"></i> Supplier part groups</button>
        <button type="button" wire:click="$set('tab', 'parts')" @class(['btn btn-sm', 'btn-accent' => $tab === 'parts', 'btn-outline' => $tab !== 'parts'])><i class="fa-solid fa-puzzle-piece"></i> Part code groups</button>
    </div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif

    @if ($tab === 'suppliers')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-truck-field"></i>Part groups a supplier supplies</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group" style="grid-column:span 2"><label>Supplier</label>
                        <select class="form-control" wire:model.live="supplierId"><option value="">—</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
                    <div class="form-group"><label>Part group</label>
                        <select class="form-control" wire:model.live="group"><option value="">—</option>@foreach ($groups as $c => $n)<option value="{{ $c }}">{{ $c }} - {{ $n }}</option>@endforeach</select></div>
                    <div class="form-group"><label>Part sub group</label>
                        <select class="form-control" wire:model.live="subGroup"><option value="">—</option>@foreach ($subs[$group] ?? [] as $c => $n)<option value="{{ $c }}">{{ $c }} - {{ $n }}</option>@endforeach</select></div>
                    @if ($canEdit)<button type="button" class="btn btn-accent btn-sm" style="align-self:end" wire:click="addGroup" @disabled($supplierId === '')><i class="fa-solid fa-plus"></i> Assign</button>@endif
                </div>
            </div>
            @if ($supplierId !== '')
                <div class="table-wrap">
                    <table class="list">
                        <thead><tr><th>Part group</th><th>Part sub group</th><th class="num">Actions</th></tr></thead>
                        <tbody>
                        @forelse ($assigned as $a)
                            <tr wire:key="sg-{{ $a->id }}"><td>{{ $a->group_code }} - {{ $groups[$a->group_code] ?? '' }}</td><td>{{ $a->sub_group_code }} - {{ $subs[$a->group_code][$a->sub_group_code] ?? '' }}</td>
                                <td class="num">@if ($canEdit)<button type="button" class="btn btn-sm btn-outline" wire:click="removeGroup({{ $a->id }})" wire:confirm="Remove this part group from the supplier?" title="Remove"><i class="fa-solid fa-xmark"></i></button>@endif</td></tr>
                        @empty
                            <tr><td colspan="3" class="muted">No part groups assigned.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @if ($group !== '' && $subGroup !== '')
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-users"></i>Suppliers of {{ $groups[$group] ?? $group }} / {{ $subs[$group][$subGroup] ?? $subGroup }} ({{ $bySub->count() }})</h2></div>
                <div class="card-body">@forelse ($bySub as $s)<span class="badge badge-gray" style="margin:2px">{{ $s->code }} &middot; {{ $s->name }}</span>@empty<span class="muted">None.</span>@endforelse</div>
            </div>
        @endif
    @else
        <div class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-puzzle-piece"></i>Part code groups ({{ number_format($rows->total()) }})</h2>
                <div class="toolbar">
                    <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Part code or description"></div>
                    <select class="form-control" wire:model.live="group"><option value="">All part groups</option>@foreach ($groups as $c => $n)<option value="{{ $c }}">{{ $c }} - {{ $n }}</option>@endforeach</select>
                    @if ($canEdit)<button type="button" class="btn btn-accent btn-sm" wire:click="saveParts"><i class="fa-solid fa-floppy-disk"></i> Update</button>@endif
                </div>
            </div>
            <div class="table-wrap">
                <table class="list">
                    <thead><tr><th>Part code</th><th>Description</th><th>Part group</th><th>Part sub group</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $r)
                        <tr wire:key="pc-{{ $r->id }}">
                            <td class="strong">{{ $r->part_code }}</td><td>{{ \Illuminate\Support\Str::limit((string) $r->description, 60) }}</td>
                            <td><select class="form-control" wire:model.live="parts.{{ $r->id }}.group" @disabled(! $canEdit)><option value="">—</option>@foreach ($groups as $c => $n)<option value="{{ $c }}">{{ $c }} - {{ $n }}</option>@endforeach</select></td>
                            <td><select class="form-control" wire:model="parts.{{ $r->id }}.sub" @disabled(! $canEdit)><option value="">—</option>@foreach ($subs[$parts[$r->id]['group'] ?? ''] ?? [] as $c => $n)<option value="{{ $c }}">{{ $c }} - {{ $n }}</option>@endforeach</select></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
        </div>
    @endif
</div>

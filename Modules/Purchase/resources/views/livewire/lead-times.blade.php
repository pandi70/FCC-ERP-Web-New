@php
    $canEdit = Gate::allows('purchase.suppliers.manage');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if ($editingId !== null)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-hourglass-half"></i>{{ $editingId ? 'Modify' : 'New' }} lead time / EOQ</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group" style="grid-column:span 2"><label>Part number *</label><input type="text" class="form-control" maxlength="60" wire:model="form.part_number" @disabled($editingId)>@error('form.part_number')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Lead days</label><input type="number" class="form-control" wire:model="form.lead_days">@error('form.lead_days')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>User lead days</label><input type="number" class="form-control" wire:model="form.user_lead_days"></div>
                    <div class="form-group"><label>Calculated lead days</label><input type="number" class="form-control" wire:model="form.calc_lead_days"></div>
                    <div class="form-group"><label>Economic order quantity</label><input type="number" class="form-control" wire:model="form.eoq">@error('form.eoq')<span class="error">{{ $message }}</span>@enderror</div>
                </div>
                <div class="toolbar" style="justify-content:flex-end;margin-top:12px">
                    <button type="button" class="btn btn-outline" wire:click="$set('editingId', null)">Cancel</button>
                    <button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                </div>
            </div>
        </div>
    @endif
    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-hourglass-half"></i>MOQ | EOQ | ROL ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Part number or description"></div>
                @if ($canEdit)<button type="button" class="btn btn-accent btn-sm" wire:click="create"><i class="fa-solid fa-plus"></i> New</button>@endif
            </div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>Part number</th><th>Description</th><th class="num">Lead days</th><th class="num">User lead days</th><th class="num">Calc. lead days</th><th class="num">EOQ</th><th>Updated by</th><th class="num">Actions</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr wire:key="lt-{{ $r->id }}"><td class="strong">{{ $r->part_number }}</td><td>{{ \Illuminate\Support\Str::limit((string) $r->description, 60) }}</td>
                        <td class="num">{{ $r->lead_days }}</td><td class="num">{{ $r->user_lead_days }}</td><td class="num">{{ $r->calc_lead_days }}</td><td class="num">{{ $r->eoq }}</td><td>{{ $r->updated_by_code }}</td>
                        <td class="num">@if ($canEdit)<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $r->id }})" title="Modify"><i class="fa-solid fa-pen-to-square"></i></button>@endif</td></tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-hourglass-half"></i>No lead times.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

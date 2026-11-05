@php
    $canEdit = Gate::allows('purchase.suppliers.manage');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if ($canEdit)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-diagram-project"></i>Map a component part code to a resource part code</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group"><label>Resource part code *</label><input type="text" class="form-control" maxlength="30" wire:model="resource" placeholder="R2500000465">@error('resource')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Component part code *</label><input type="text" class="form-control" maxlength="30" wire:model="component">@error('component')<span class="error">{{ $message }}</span>@enderror</div>
                    <button type="button" class="btn btn-accent btn-sm" style="align-self:end" wire:click="add"><i class="fa-solid fa-plus"></i> Add</button>
                </div>
            </div>
        </div>
    @endif
    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-diagram-project"></i>Resource part mapping ({{ number_format($rows->total()) }})</h2>
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Resource or component part code"></div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>Resource part code</th><th>Resource description</th><th>Component part code</th><th>Component description</th><th>Mapped by</th><th class="num">Actions</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr wire:key="rm-{{ $r->id }}"><td class="strong">{{ $r->resource_part_code }}</td><td>{{ \Illuminate\Support\Str::limit((string) $r->resource_description, 40) }}</td>
                        <td>{{ $r->component_part_code }}</td><td>{{ \Illuminate\Support\Str::limit((string) $r->component_description, 50) }}</td><td>{{ $r->created_by_code }}</td>
                        <td class="num">@if ($canEdit)<button type="button" class="btn btn-sm btn-outline" wire:click="remove({{ $r->id }})" wire:confirm="Remove this mapping?" title="Remove"><i class="fa-solid fa-xmark"></i></button>@endif</td></tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="fa-solid fa-diagram-project"></i>No mappings.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

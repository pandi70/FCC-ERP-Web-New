@php($badge = ['draft' => 'badge-gray', 'checking' => 'badge-yellow', 'released' => 'badge-blue', 'live' => 'badge-green', 'superseded' => 'badge-gray', 'cancelled' => 'badge-red'])
<div x-data="{ open: false }" @keydown.escape.window="open = false">
    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-diagram-project"></i>Assembly BOMs ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="BOM, serial, WO, tag" wire:model.live.debounce.400ms="search"></div>
                <select class="form-control" wire:model.live="stage"><option value="">All stages</option>@foreach ($stages as $k => $s)<option value="{{ $k }}">{{ $s }}</option>@endforeach</select>
                @can('bom.assembly.create')<button type="button" class="btn btn-accent" @click="open = true"><i class="fa-solid fa-plus"></i> New BOM</button>@endcan
            </div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>BOM no</th><th>WO no</th><th>Serial no</th><th>Tag no</th><th>BOM date</th><th class="num">Lines</th><th>MS-4B</th><th>Stage</th></tr></thead>
                <tbody>
                @forelse ($rows as $b)
                    <tr wire:key="b{{ $b->id }}">
                        <td class="strong"><a href="{{ route('bom.assembly.show', $b->bom_no) }}">{{ $b->bom_no }}</a></td><td>{{ $b->wo_no }}</td><td>{{ $b->serial_no }}</td><td>{{ $b->tag_no }}</td>
                        <td>{{ $b->bom_date ? \Illuminate\Support\Carbon::parse($b->bom_date)->format('d-m-Y') : '' }}</td><td class="num">{{ $b->line_count }}</td>
                        <td>{{ $b->assembly_date ? \Illuminate\Support\Carbon::parse($b->assembly_date)->format('d-m-Y') : '' }}</td><td><span class="badge {{ $badge[$b->stage] ?? 'badge-gray' }}">{{ $stages[$b->stage] ?? $b->stage }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-diagram-project"></i>No BOMs found.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>

    <div class="modal-backdrop" x-show="open" x-cloak x-transition.opacity @click.self="open = false">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="bom-new-title">
            <div class="modal-header"><h2 id="bom-new-title"><i class="fa-solid fa-diagram-project"></i> New Assembly BOM</h2><button type="button" class="modal-close" @click="open = false" aria-label="Close"><i class="fa-solid fa-xmark"></i></button></div>
            <div class="modal-body">
                <div class="form-group"><label>Serial number *</label>
                    <select class="form-control" wire:model="serial"><option value="">Select a serial without a BOM ({{ $serials->count() }})</option>@foreach ($serials as $s)<option value="{{ $s->serial_no }}">{{ $s->serial_no }} - {{ $s->wo_no }}{{ $s->tag_no ? ' - '.$s->tag_no : '' }}</option>@endforeach</select>
                    @error('serial')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Copy lines from BOM</label><input type="text" class="form-control" placeholder="Optional, e.g. B2500561" wire:model="copyFrom">@error('copy_from')<span class="error">{{ $message }}</span>@enderror</div>
            </div>
            <div class="modal-footer"><span style="flex:1"></span><button type="button" class="btn btn-outline" @click="open = false">Cancel</button><button type="button" class="btn btn-primary" wire:click="create">Create BOM</button></div>
        </div>
    </div>
</div>

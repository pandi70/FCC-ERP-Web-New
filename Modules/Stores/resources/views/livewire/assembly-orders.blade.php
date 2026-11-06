@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $err = fn (string $f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '';
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }} <a href="{{ route('stores.issues') }}">Go to Issue Slip</a></div>@endif
    @error('bom')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
    @if ($ready)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clipboard-list"></i>New assembly order &middot; {{ $ready->serial_no }}</h2><button type="button" class="btn btn-outline btn-sm" wire:click="$set('bomNo', '')">Close</button></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>WO no</label><input type="text" class="form-control" disabled value="{{ $ready->wo_no }}"></div>
                <div class="form-group"><label>BOM no</label><input type="text" class="form-control" disabled value="{{ $ready->bom_no }}"></div>
                <div class="form-group"><label>Quantity * (max {{ $n($ready->balance) }})</label><input type="number" step="any" min="0" class="form-control" wire:model.live.debounce.400ms="form.qty">{!! $err('form.qty') !!}{!! $err('qty') !!}</div>
                <div class="form-group"><label>Due date *</label><input type="date" class="form-control" wire:model="form.due_date">{!! $err('form.due_date') !!}</div>
                <div class="form-group" style="grid-column:1/-1"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="form.remarks"></div>
            </div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Part number</th><th>Description</th><th>Unit</th><th class="num">Required</th><th class="num">Store stock</th><th></th></tr></thead>
                <tbody>@foreach ($parts as $part => $need)<tr wire:key="p{{ md5($part) }}"><td class="strong">{{ $part }}</td><td>{{ \Illuminate\Support\Str::limit(str_replace(["\r", "\n"], ' ', (string) ($info[$part]->description ?? '')), 50) }}</td><td>{{ $info[$part]->uom ?? '' }}</td><td class="num">{{ $n($need) }}</td><td class="num">{{ $n($info[$part]->on_hand ?? 0) }}</td>
                    <td><button type="button" class="btn btn-sm btn-danger" wire:click="removePart(@js($part))" title="Delete part number"><i class="fa-solid fa-xmark"></i></button></td></tr>@endforeach</tbody>
            </table></div>
            <div class="card-footer form-actions">
                @if ($removed)<button type="button" class="btn btn-outline" wire:click="restoreParts">Restore {{ count($removed) }} removed</button>@endif
                @can('stores.assembly-order')<button type="button" class="btn btn-accent" wire:click="save" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i> Save assembly order</button>@endcan
            </div>
        </div>
    @endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-clipboard-list"></i>BOMs ready for an assembly order ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar"><label style="display:flex;gap:6px;align-items:center;margin:0"><input type="checkbox" wire:model.live="onlyCovered"> No shortage only</label>
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Serial, WO, BOM" wire:model.live.debounce.400ms="search"></div></div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>WO no</th><th>Serial no</th><th>Tag no</th><th>BOM</th><th>Assembly date</th><th class="num">Qty</th><th class="num">To order</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="b{{ md5($r->bom_no) }}"><td>{{ $r->wo_no }}</td><td class="strong">{{ $r->serial_no }}</td><td>{{ $r->tag_no }}</td><td>{{ $r->bom_no }}</td><td>{{ $r->assembly_date ? \Illuminate\Support\Carbon::parse($r->assembly_date)->format('d-m-Y') : '' }}</td><td class="num">{{ $n($r->qty) }}</td><td class="num">{{ $n($r->balance) }}</td>
                    <td><button type="button" class="btn btn-sm btn-edit" wire:click="open(@js($r->bom_no))" title="Raise"><i class="fa-solid fa-plus"></i></button></td></tr>
            @empty
                <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-clipboard-list"></i>No BOMs are waiting for an assembly order.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

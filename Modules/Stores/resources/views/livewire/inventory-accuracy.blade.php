@php($n = fn ($v) => (float) $v == 0.0 ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'))
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @can('stores.adjust')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-scale-balanced"></i>Inventory adjustment</h2></div>
            <div class="card-body fgrid">
                <div class="form-group" style="grid-column:span 2" wire:key="p-{{ md5($part) }}"><label>Part number *</label>@include('purchase::partials.combo', ['value' => $part, 'by' => 'number', 'model' => 'part', 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.'])@error('part')<span class="error">{{ $message }}</span>@enderror @error('part_number')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>System stock</label><input type="text" class="form-control" disabled value="{{ $system === null ? '' : ($n($system) ?: '0') }}"></div>
                <div class="form-group"><label>Store stock (counted) *</label><input type="number" step="any" min="0" class="form-control" wire:model="counted">@error('counted')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="grid-column:span 3"><label>Remarks *</label><input type="text" class="form-control" maxlength="300" wire:model="remarks">@error('remarks')<span class="error">{{ $message }}</span>@enderror @error('date')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Update</button></div>
            </div>
        </div>
    @endcan
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Adjustments ({{ number_format($rows->total()) }})</h2></div>
        <div class="table-wrap"><table class="list"><thead><tr><th>Number</th><th>Date</th><th>Part number</th><th class="num">Added</th><th class="num">Removed</th><th class="num">Unit value</th><th>Remarks</th><th>By</th></tr></thead>
            <tbody>@forelse ($rows as $r)<tr wire:key="a{{ $r->id }}"><td class="strong">{{ $r->adj_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->adj_date)->format('d-m-Y') }}</td><td>{{ $r->part_number }}</td><td class="num">{{ $n($r->qty_in) }}</td><td class="num">{{ $n($r->qty_out) }}</td><td class="num">{{ number_format((float) $r->unit_value, 2) }}</td><td>{{ $r->remarks }}</td><td>{{ $r->created_by_code }}</td></tr>
            @empty<tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-scale-balanced"></i>No adjustments.</div></td></tr>@endforelse</tbody></table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

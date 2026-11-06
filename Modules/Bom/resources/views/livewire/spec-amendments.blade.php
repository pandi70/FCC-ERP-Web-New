<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @can('bom.spec.manage')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-file-pen"></i>New spec amendment</h2></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Amendment number *</label><input type="text" class="form-control" maxlength="30" wire:model="form.amendment_no">@error('form.amendment_no')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Serial number *</label><input type="text" class="form-control" maxlength="40" wire:model="form.serial_no">@error('form.serial_no')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group" style="grid-column:span 2"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="form.remarks"></div>
            </div>
            <div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
        </div>
    @endcan
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Spec amendments ({{ number_format($rows->total()) }})</h2><span class="muted">Closes when the amended BOM is released for indent.</span></div>
        <div class="table-wrap"><table class="list"><thead><tr><th>Amendment</th><th>Date</th><th>WO no</th><th>Serial no</th><th>Remarks</th><th>New BOM</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($rows as $r)<tr wire:key="s{{ $r->id }}"><td class="strong">{{ $r->amendment_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->amendment_date)->format('d-m-Y') }}</td><td>{{ $r->wo_no }}</td><td>{{ $r->serial_no }}</td><td>{{ $r->remarks }}</td><td>{{ $r->bom_no }}</td>
                <td><span class="badge {{ $r->cancelled ? 'badge-gray' : ($r->bom_no ? 'badge-green' : 'badge-yellow') }}">{{ $r->cancelled ? 'Cancelled' : ($r->bom_no ? 'Closed' : 'Waiting for BOM') }}</span></td>
                <td>@if (! $r->cancelled && ! $r->bom_no)@can('bom.spec.manage')<button type="button" class="btn btn-sm btn-danger" wire:click="cancel({{ $r->id }})" wire:confirm="Cancel this amendment?" title="Cancel"><i class="fa-solid fa-xmark"></i></button>@endcan @endif</td></tr>
            @empty<tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-file-pen"></i>No spec amendments.</div></td></tr>@endforelse</tbody></table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

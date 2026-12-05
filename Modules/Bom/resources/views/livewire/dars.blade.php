@php
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    $verdict = fn ($v, $on) => $on === null ? 'Pending' : ($v ? 'Approved' : 'Not approved');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @can('bom.dar.raise')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-triangle-exclamation"></i>New Deviation Authorization Request</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group"><label>PO number *</label><input type="text" class="form-control" maxlength="20" wire:model="dar.po_no">@error('dar.po_no')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Part number *</label><input type="text" class="form-control" maxlength="60" wire:model="dar.part_number">@error('dar.part_number')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Deviation qty *</label><input type="number" step="any" min="0" class="form-control" wire:model="dar.qty">@error('dar.qty')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Trace / heat number</label><input type="text" class="form-control" maxlength="60" wire:model="dar.trace_no"></div>
                    <div class="form-group"><label>GRN reference</label><input type="text" class="form-control" maxlength="20" wire:model="dar.grn_ref">@error('dar.grn_ref')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>NCR number</label><input type="text" class="form-control" maxlength="30" wire:model="dar.ncr_no"></div>
                </div>
                <div class="form-group"><label>Deviation from specification *</label><textarea class="form-control" rows="2" maxlength="500" wire:model="dar.deviation"></textarea>@error('dar.deviation')<span class="error">{{ $message }}</span>@enderror</div>
                <button type="button" class="btn btn-primary" wire:click="raise"><i class="fa-solid fa-paper-plane"></i> Raise DAR</button>
            </div>
        </div>
    @endcan

    @if ($deciding)
        @php($d = $rows->firstWhere('id', $deciding) ?? \Illuminate\Support\Facades\DB::table('bom_dars')->find($deciding))
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-stamp"></i>{{ $d->dar_no }}: approval {{ $d->approved1_on === null ? 1 : 2 }}</h2></div>
            <div class="card-body fgrid">
                @error('decision')<div class="alert alert-danger" style="grid-column:1/-1"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                <div class="form-group"><label>Decision *</label><select class="form-control" wire:model="decision"><option value="">Choose</option><option value="1">Approved</option><option value="0">Not approved</option></select></div>
                <div class="form-group" style="grid-column:span 2"><label>Remarks * (up to 75 characters)</label><input type="text" class="form-control" maxlength="75" wire:model="remarks"></div>
                <div class="form-group" style="align-self:end"><div class="toolbar"><button type="button" class="btn btn-primary" wire:click="decide">Save</button><button type="button" class="btn btn-outline" wire:click="$set('deciding', null)">Cancel</button></div></div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-triangle-exclamation"></i>Deviations ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <label class="form-check"><input type="checkbox" wire:model.live="pendingOnly"> <span>Pending approval</span></label>
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="DAR, PO, part, GRN" wire:model.live.debounce.400ms="search"></div>
            </div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>DAR no</th><th>Date</th><th>PO</th><th>Part number</th><th class="num">Qty</th><th>GRN</th><th>Deviation</th><th>Approval 1</th><th>Approval 2</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="d{{ $r->id }}"><td class="strong">{{ $r->dar_no }}</td><td>{{ $date($r->dar_date) }}</td><td>{{ $r->po_no }}</td><td>{{ $r->part_number }}<br><span class="muted">{{ \Illuminate\Support\Str::limit((string) $r->description, 40) }}</span></td>
                    <td class="num">{{ (float) $r->qty }}</td><td>{{ $r->grn_ref }}</td><td>{{ $r->deviation }}</td>
                    <td>{{ $verdict($r->approved1, $r->approved1_on) }}@if ($r->approved1_on)<br><span class="muted">{{ $r->approved1_by_code }} {{ $date($r->approved1_on) }}: {{ $r->remarks1 }}</span>@endif</td>
                    <td>{{ $verdict($r->approved2, $r->approved2_on) }}@if ($r->approved2_on)<br><span class="muted">{{ $r->approved2_by_code }} {{ $date($r->approved2_on) }}: {{ $r->remarks2 }}</span>@endif</td>
                    <td>@if ($r->approved2_on === null)@can('bom.dar.approve')<button type="button" class="btn btn-sm btn-edit" wire:click="choose({{ $r->id }})" title="Approve"><i class="fa-solid fa-stamp"></i></button>@endcan @endif</td></tr>
            @empty
                <tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-triangle-exclamation"></i>No deviations found.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

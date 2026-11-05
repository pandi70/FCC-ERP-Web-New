<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-triangle-exclamation"></i>Failure analysis</h2>
            <div class="toolbar">
                <input type="text" class="form-control" style="width:200px" wire:model.live.debounce.500ms="woNo" placeholder="Work order no, e.g. 260101EX">
                @can('purchase.orders.create')@if ($lines->isNotEmpty())<button type="button" class="btn btn-accent btn-sm" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Update</button>@endif @endcan
            </div>
        </div>
        @if ($woNo !== '')
            <div class="table-wrap">
                <table class="list">
                    <thead><tr><th>Serial no</th><th>Description</th><th>CDD</th><th>Ex-works</th><th>Failure reason</th><th>Remarks</th></tr></thead>
                    <tbody>
                    @forelse ($lines as $l)
                        <tr wire:key="fa-{{ $l->serial_no }}">
                            <td class="strong">{{ $l->serial_no }}</td><td>{{ \Illuminate\Support\Str::limit($l->description, 40) }}</td>
                            <td>{{ $l->cdd ? \Illuminate\Support\Carbon::parse($l->cdd)->format('d-m-Y') : '' }}</td><td>{{ $l->exworks_date ? \Illuminate\Support\Carbon::parse($l->exworks_date)->format('d-m-Y') : '' }}</td>
                            <td><select class="form-control" wire:model="entries.{{ $l->serial_no }}.reason"><option value="">—</option>@foreach ($reasons as $c => $r)<option value="{{ $c }}">{{ $r }}</option>@endforeach</select></td>
                            <td><input type="text" class="form-control" maxlength="150" wire:model="entries.{{ $l->serial_no }}.remarks"></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">No serial numbers for this work order.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <div class="card-body"><p class="muted">Enter a work order number to record why its serial numbers were delayed.</p></div>
        @endif
    </div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i>Recently recorded</h2></div>
        <table class="list">
            <thead><tr><th>Work order</th><th>Serial no</th><th>Reason</th><th>Remarks</th><th>By</th></tr></thead>
            <tbody>
            @forelse ($recent as $r)<tr><td>{{ $r->wo_no }}</td><td>{{ $r->serial_no }}</td><td>{{ $reasons[$r->reason_code] ?? $r->reason_code }}</td><td>{{ $r->remarks }}</td><td>{{ $r->updated_by_code }}</td></tr>
            @empty<tr><td colspan="5" class="muted">None yet.</td></tr>@endforelse
            </tbody>
        </table>
    </div>
</div>

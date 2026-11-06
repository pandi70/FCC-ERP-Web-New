@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    $err = fn (string ...$fields) => collect($fields)->map(fn ($f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '')->implode('');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['srn', 'quality', 'stock'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @can('machineshop.log')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-truck-ramp-box"></i>New SRN</h2></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Shop order or LR number *</label><input type="text" class="form-control" placeholder="SO2510002 or LR230002" wire:model.live.debounce.500ms="raise.order_no">{!! $err('raise.order_no', 'order_no') !!}</div>
                <div class="form-group"><label>Part / pending</label><input type="text" class="form-control" disabled value="{{ $source ? $source['part'].' / '.$n($source['pending']) : '' }}"></div>
                <div class="form-group"><label>Quantity *</label><input type="number" step="any" min="0" class="form-control" wire:model="raise.qty">{!! $err('raise.qty', 'qty') !!}</div>
                <div class="form-group"><label>Heat number</label><input type="text" class="form-control" maxlength="40" wire:model="raise.heat_no"></div>
                <div class="form-group"><label>Against returned SRN</label><input type="text" class="form-control" maxlength="20" placeholder="Only for work sent back" wire:model="raise.ret_srn_no"></div>
                <div class="form-group" style="grid-column:span 2"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="raise.remarks"></div>
                <div class="form-group" style="align-self:end"><button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Raise</button></div>
            </div>
        </div>
    @endcan
    @if ($open)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clipboard-check"></i>Quality: {{ $open->srn_no }} &middot; {{ $open->part_number }} &middot; Qty {{ $n($open->raised_qty) }}</h2><button type="button" class="btn btn-outline btn-sm" wire:click="$set('srnId', null)">Close</button></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>QA date *</label><input type="date" class="form-control" wire:model="qa.qa_on">{!! $err('qa.qa_on', 'qa_on') !!}</div>
                @foreach (['accepted_qty' => 'Accepted', 'scrap_qty' => 'Scrap', 'nrdc_qty' => 'NRDC', 'return_qty' => 'Return to shop', 'process_def_qty' => 'Process defect', 'material_def_qty' => 'Material defect'] as $f => $label)<div class="form-group"><label>{{ $label }}</label><input type="number" step="any" min="0" class="form-control" wire:model="qa.{{ $f }}"></div>@endforeach
                <div class="form-group"><label>Return reason</label><select class="form-control" wire:model="qa.return_reason_id"><option value="">—</option>@foreach ($reasons as $id => $r)<option value="{{ $id }}">{{ $r }}</option>@endforeach</select>{!! $err('return_reason_id') !!}</div>
                <div class="form-group"><label>Operator</label><select class="form-control" wire:model="qa.return_operator_code"><option value="">—</option>@foreach ($employees as $c => $name)<option value="{{ $c }}">{{ $name }}</option>@endforeach</select></div>
                <div class="form-group"><label>Supplier (for NRDC)</label><select class="form-control" wire:model="qa.supplier_id"><option value="">—</option>@foreach ($suppliers as $id => $s)<option value="{{ $id }}">{{ $s }}</option>@endforeach</select>{!! $err('supplier_id') !!}</div>
                <div class="form-group" style="grid-column:1/-1"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="qa.qa_remarks"></div>
            </div>
            @can('machineshop.quality')<div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="saveQa"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>@endcan
        </div>
    @endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Shop receipt notes ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">@can('stores.issue')<label style="margin:0">Receive date</label><input type="date" class="form-control" wire:model="storeOn">{!! $err('store_on') !!}@endcan
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="SRN, order, part" wire:model.live.debounce.400ms="search"></div></div></div>
        <div class="table-wrap"><table class="list"><thead><tr><th>SRN</th><th>Date</th><th>Order</th><th>Part number</th><th class="num">Raised</th><th class="num">Accepted</th><th class="num">Scrap</th><th class="num">NRDC</th><th class="num">Returned</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($rows as $s)<tr wire:key="s{{ $s->id }}"><td class="strong">{{ $s->srn_no }}</td><td>{{ $date($s->srn_date) }}</td><td>{{ $s->order_no }}</td><td>{{ $s->part_number }}</td><td class="num">{{ $n($s->raised_qty) }}</td><td class="num">{{ $n($s->accepted_qty) }}</td><td class="num">{{ $n($s->scrap_qty) }}</td><td class="num">{{ $n($s->nrdc_qty) }}</td><td class="num">{{ $n($s->return_qty) }}</td>
                <td><span class="badge {{ $s->store_received ? 'badge-green' : ($s->qa_on ? 'badge-blue' : 'badge-yellow') }}">{{ $s->store_received ? 'Received '.$date($s->store_on) : ($s->qa_on ? 'Awaiting Stores' : 'Awaiting Quality') }}</span></td>
                <td>@if (! $s->store_received)<div class="toolbar"><button type="button" class="btn btn-sm btn-edit" wire:click="open({{ $s->id }})" title="Quality"><i class="fa-solid fa-clipboard-check"></i></button>@if ($s->qa_on)@can('stores.issue')<button type="button" class="btn btn-sm btn-accent" wire:click="receive({{ $s->id }})" title="Receive"><i class="fa-solid fa-check"></i></button>@endcan @endif</div>@endif</td></tr>
            @empty<tr><td colspan="11"><div class="empty-state"><i class="fa-solid fa-truck-ramp-box"></i>No SRNs found.</div></td></tr>@endforelse</tbody></table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

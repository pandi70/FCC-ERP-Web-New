@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    $err = fn (string ...$fields) => collect($fields)->map(fn ($f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '')->implode('');
    $live = $o->cancel_by_code === null;
@endphp
<div>
    <div class="toolbar" style="margin-bottom:14px"><a href="{{ route('machineshop.orders.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if (session('status'))<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</div>@endif
    @foreach (['order', 'issue', 'stock', 'routing', 'quality', 'subcontract', 'cancel', 'materials'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    <div class="welcome-banner"><div>
        <h2 class="wb-title">{{ $o->order_no }} &middot; {{ $o->part_number }}</h2>
        <p class="wb-sub">{{ \Illuminate\Support\Str::limit(str_replace(["\r", "\n"], ' ', (string) $part), 80) }} &middot; Qty {{ $n($o->qty) }} &middot; {{ $date($o->order_date) }}@if ($o->serial_no) &middot; Serial {{ $o->serial_no }}@endif &middot; by {{ $o->raised_by_code }}</p>
        <p class="wb-sub">Accepted {{ $n($o->acc_qty) }} &middot; Rejected {{ $n($o->rej_qty) }} &middot; Estimated cost {{ number_format((float) $o->est_cost, 2) }} &middot; Actual {{ number_format((float) $o->act_cost, 2) }}@if (! $live) &middot; <strong>Cancelled {{ $date($o->cancel_on) }}</strong>@endif</p>
    </div></div>

    @if ($live && ! $o->issued)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-industry"></i>Production</h2>@if ($o->prod_by_code)<span class="muted">{{ $o->prod_by_code }}</span>@endif</div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Expected completion *</label><input type="date" class="form-control" wire:model="accept.exp_date">{!! $err('accept.exp_date') !!}</div>
                <div class="form-group" style="align-self:end"><label style="display:flex;gap:6px;align-items:center"><input type="checkbox" wire:model="accept.engineering"> Engineering advice needed</label></div>
            </div>
            @can('machineshop.order')<div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="saveAccept"><i class="fa-solid fa-floppy-disk"></i> Accept</button></div>@endcan
        </div>
    @endif

    @if ($live && (int) $o->prod_status === 1)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-compass-drafting"></i>Engineering advice: raw material</h2><button type="button" class="btn btn-outline btn-sm" wire:click="addMaterial"><i class="fa-solid fa-plus"></i> Add line</button></div>
            <div class="table-wrap"><table class="list"><thead><tr><th>Part number</th><th class="num">Qty</th></tr></thead>
                <tbody>@foreach ($materials as $i => $m)<tr wire:key="e{{ $i }}-{{ md5((string) $m['part_number']) }}"><td style="min-width:320px">@include('purchase::partials.combo', ['value' => (string) $m['part_number'], 'by' => 'number', 'model' => "materials.$i.part_number", 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.'])</td><td><input type="number" step="any" min="0" class="form-control" style="width:110px;margin-left:auto" wire:model="materials.{{ $i }}.qty"></td></tr>@endforeach</tbody></table></div>
            @can('machineshop.engineering')<div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="saveEngineering"><i class="fa-solid fa-floppy-disk"></i> Save advice</button></div>@endcan
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-cubes"></i>Raw material and store issue</h2>
            @if ($live && ! $o->issued && (int) $o->prod_status === 2)@can('stores.issue')<div class="toolbar"><label style="margin:0">Issue date</label><input type="date" class="form-control" wire:model="issueDate">{!! $err('issueDate', 'issue_date') !!}</div>@endcan @endif</div>
        <div class="table-wrap"><table class="list"><thead><tr><th class="num">S.no</th><th>Part number</th><th class="num">Required</th><th class="num">Store stock</th><th>Heat no</th><th class="num">Issued</th></tr></thead>
            <tbody>@forelse ($lines as $m)<tr wire:key="m{{ $m->id }}"><td class="num">{{ $m->sno }}</td><td class="strong">{{ $m->part_number }}</td><td class="num">{{ $n($m->qty) }}</td><td class="num">{{ $n($m->on_hand) }}</td>
                @if ($live && ! $o->issued && (int) $o->prod_status === 2)
                    <td><input type="text" class="form-control" maxlength="40" wire:model="issue.{{ $m->id }}.heat_no"></td><td><input type="number" step="any" min="0" class="form-control" style="width:110px;margin-left:auto" wire:model="issue.{{ $m->id }}.qty"></td>
                @else<td>{{ $m->heat_no }}</td><td class="num">{{ $n($m->issued_qty) }}@if ($m->issued_on) <span class="muted">{{ $date($m->issued_on) }}</span>@endif</td>@endif</tr>
            @empty<tr><td colspan="6"><div class="empty-state">No raw material on this order.</div></td></tr>@endforelse</tbody></table></div>
        @if ($live && ! $o->issued && (int) $o->prod_status === 2 && $lines->isNotEmpty())@can('stores.issue')<div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="saveIssue"><i class="fa-solid fa-floppy-disk"></i> Save store issue</button></div>@endcan @endif
    </div>

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-route"></i>Operation route</h2>@if ($live)<button type="button" class="btn btn-outline btn-sm" wire:click="addOperation"><i class="fa-solid fa-plus"></i> Add operation</button>@endif</div>
        <div class="table-wrap"><table class="list"><thead><tr><th class="num">Seq</th><th>Operation</th><th>Machine</th><th class="num">Run time (min)</th><th class="num">Set time (min)</th><th class="num">Est. cost</th><th class="num">Act. cost</th><th></th></tr></thead>
            <tbody>@forelse ($routing as $i => $r)<tr wire:key="r{{ $i }}"><td class="num">{{ $i + 1 }}</td>
                <td><select class="form-control" wire:model="routing.{{ $i }}.op_code"><option value="">—</option>@foreach ($operations as $c => $name)<option value="{{ $c }}">{{ $name }}</option>@endforeach</select></td>
                <td><select class="form-control" wire:model="routing.{{ $i }}.machine_code"><option value="">—</option>@foreach ($machines as $c => $name)<option value="{{ $c }}">{{ $name }}</option>@endforeach</select></td>
                <td><input type="number" step="any" min="0" class="form-control" style="width:100px;margin-left:auto" wire:model="routing.{{ $i }}.run_time"></td><td><input type="number" step="any" min="0" class="form-control" style="width:100px;margin-left:auto" wire:model="routing.{{ $i }}.set_time"></td>
                <td class="num">{{ number_format((float) ($route[$i]->est_cost ?? 0), 2) }}</td><td class="num">{{ number_format((float) ($route[$i]->act_cost ?? 0), 2) }}</td>
                <td><button type="button" class="btn btn-sm btn-danger" wire:click="removeOperation({{ $i }})"><i class="fa-solid fa-xmark"></i></button></td></tr>
            @empty<tr><td colspan="8"><div class="empty-state">No operations yet.</div></td></tr>@endforelse</tbody></table></div>
        @if ($live)@can('machineshop.order')<div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="saveRouting"><i class="fa-solid fa-floppy-disk"></i> Save route</button></div>@endcan @endif
    </div>

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-clipboard-list"></i>Operation details</h2><a href="{{ route('machineshop.log', ['order' => $o->order_no]) }}" class="btn btn-outline btn-sm">Daily Production Log</a></div>
        <div class="table-wrap"><table class="list"><thead><tr><th class="num">Seq</th><th>Date</th><th>Operation</th><th>Machine</th><th>Operator</th><th class="num">Qty</th><th class="num">Accepted</th><th class="num">Rework</th><th class="num">Rejected</th><th>QA</th><th></th></tr></thead>
            <tbody>@forelse ($entries as $e)<tr wire:key="q{{ $e->id }}"><td class="num">{{ $e->seq }}@if ($e->rework) R @endif</td><td>{{ $date($e->op_date) }}</td><td>{{ $operations[$e->op_code] ?? $e->op_code }}</td><td>{{ $machines[$e->machine_code] ?? $e->machine_code }}</td><td>{{ $e->operator_code }}</td><td class="num">{{ $n($e->qty) }}</td>
                @foreach (['acc', 'rw', 'rej'] as $f)<td><input type="number" step="any" min="0" class="form-control" style="width:85px;margin-left:auto" wire:model="qa.{{ $e->id }}.{{ $f }}"></td>@endforeach
                <td>{{ $e->qa_by_code }} {{ $date($e->qa_on) }}</td><td>@can('machineshop.quality')<button type="button" class="btn btn-sm btn-edit" wire:click="saveQa({{ $e->id }})" title="Save"><i class="fa-solid fa-check"></i></button>@endcan</td></tr>
            @empty<tr><td colspan="11"><div class="empty-state">No work logged yet.</div></td></tr>@endforelse</tbody></table></div>
    </div>

    @if ($srns->isNotEmpty())
        <div class="card"><div class="card-header"><h2><i class="fa-solid fa-truck-ramp-box"></i>Shop receipt notes</h2><a href="{{ route('machineshop.srns', ['q' => $o->order_no]) }}" class="btn btn-outline btn-sm">Open SRN</a></div>
            <div class="table-wrap"><table class="list"><thead><tr><th>SRN</th><th>Date</th><th class="num">Raised</th><th class="num">Accepted</th><th class="num">Scrap</th><th class="num">NRDC</th><th class="num">Returned</th><th>Stores</th></tr></thead>
                <tbody>@foreach ($srns as $s)<tr><td class="strong">{{ $s->srn_no }}</td><td>{{ $date($s->srn_date) }}</td><td class="num">{{ $n($s->raised_qty) }}</td><td class="num">{{ $n($s->accepted_qty) }}</td><td class="num">{{ $n($s->scrap_qty) }}</td><td class="num">{{ $n($s->nrdc_qty) }}</td><td class="num">{{ $n($s->return_qty) }}</td><td>{{ $s->store_received ? $date($s->store_on) : '' }}</td></tr>@endforeach</tbody></table></div></div>
    @endif

    @if ($live)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-fire"></i>WPS mapping</h2></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Joint weld</label><select class="form-control" wire:model="wps.joint"><option value="">NA</option>@foreach ($docs as $id => $d)<option value="{{ $id }}">{{ $d }}</option>@endforeach</select></div>
                <div class="form-group"><label>Overlay weld</label><select class="form-control" wire:model="wps.overlay"><option value="">NA</option>@foreach ($docs as $id => $d)<option value="{{ $id }}">{{ $d }}</option>@endforeach</select></div>
                @can('machineshop.order')<div class="form-group" style="align-self:end"><button type="button" class="btn btn-outline" wire:click="saveWps">Save</button></div>@endcan
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-truck-arrow-right"></i>Sub-contract request</h2>@if ($o->sc_flag)<span class="muted">On PO {{ $n($o->sc_po_qty) }} &middot; Sent {{ $n((float) $o->sc_dc_qty - (float) $o->sc_ret_dc_qty) }} &middot; Back good {{ $n($o->grn_acc_qty) }}@foreach ($purchaseOrders as $p) &middot; <a href="{{ route('purchase.orders.show', $p->id) }}">{{ $p->po_no }}</a>@endforeach</span>@endif</div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Quantity</label><input type="number" step="any" min="0" class="form-control" wire:model="sub.qty"></div>
                <div class="form-group"><label>From step</label><input type="number" min="1" class="form-control" wire:model="sub.from_seq"></div>
                <div class="form-group"><label>To step</label><input type="number" min="1" class="form-control" wire:model="sub.to_seq"></div>
                <div class="form-group"><label>Required by</label><input type="date" class="form-control" wire:model="sub.req_date"></div>
            </div>
            @can('machineshop.order')<div class="card-footer form-actions">@if ($o->sc_flag)<button type="button" class="btn btn-outline" wire:click="dropSubcontract">Cancel request</button>@endif<button type="button" class="btn btn-accent" wire:click="saveSubcontract"><i class="fa-solid fa-floppy-disk"></i> Save request</button></div>@endcan
        </div>
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-ban"></i>Cancel order</h2>@if ($o->prod_cancel_by_code)<span class="badge badge-red">Cancelled by Production: Stores to take the material back</span>@endif</div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Date *</label><input type="date" class="form-control" wire:model="cancel.date">{!! $err('cancel.date') !!}</div>
                <div class="form-group"><label>Reason *</label><select class="form-control" wire:model="cancel.reason_id"><option value="">—</option>@foreach ($reasons as $id => $r)<option value="{{ $id }}">{{ $r }}</option>@endforeach</select></div>
                <div class="form-group" style="grid-column:span 2"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="cancel.remarks"></div>
            </div>
            <div class="card-footer form-actions">
                @if ($o->prod_cancel_by_code)@can('stores.issue')<button type="button" class="btn btn-accent" wire:click="storesCancel" wire:confirm="Take the issued material back into stock?">Take material back</button>@endcan
                @else @can('machineshop.order')<button type="button" class="btn btn-danger" wire:click="saveCancel" wire:confirm="Cancel this shop order?"><i class="fa-solid fa-ban"></i> Cancel order</button>@endcan @endif
            </div>
        </div>
    @endif
</div>

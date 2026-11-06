@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $err = fn (string ...$fields) => collect($fields)->map(fn ($f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '')->implode('');
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
@endphp
<div>
    <div class="toolbar" style="margin-bottom:14px"><a href="{{ route('quality.line-rejections.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if (session('status'))<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</div>@endif
    @foreach (['stock', 'decision', 'scrap'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach

    @if ($r === null)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-ban"></i>New line rejection</h2></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Rejected from *</label><select class="form-control" wire:model.live="raise.source"><option value="S">Stock</option><option value="A">Assembly</option></select></div>
                <div class="form-group"><label>Date *</label><input type="date" class="form-control" wire:model="raise.lr_date">{!! $err('raise.lr_date', 'lr_date') !!}</div>
                @if ($raise['source'] === 'A')
                    <div class="form-group"><label>Issue slip number *</label><input type="text" class="form-control" placeholder="e.g. IssQ2600002" wire:model.live.debounce.500ms="issueNo"></div>
                    <div class="form-group"><label>Part number *</label><select class="form-control" wire:model="raise.issue_line_id"><option value="">—</option>@foreach ($issueLines as $l)<option value="{{ $l->id }}">{{ $l->part_number }} ({{ $n((float) $l->qty - (float) $l->qty_returned - (float) $l->qty_line_rejected) }})</option>@endforeach</select>{!! $err('issue_line_id') !!}</div>
                @else
                    <div class="form-group" style="grid-column:span 2" wire:key="p-{{ md5((string) $raise['part_number']) }}"><label>Part number *</label>@include('purchase::partials.combo', ['value' => (string) $raise['part_number'], 'by' => 'number', 'model' => 'raise.part_number', 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.']){!! $err('part_number') !!}</div>
                @endif
                <div class="form-group"><label>Quantity *</label><input type="number" step="any" min="0" class="form-control" wire:model="raise.qty">{!! $err('raise.qty', 'qty') !!}</div>
                <div class="form-group"><label>Traceability / batch</label><input type="text" class="form-control" maxlength="40" wire:model="raise.batch_no"></div>
                <div class="form-group" style="grid-column:span 2"><label>Remarks *</label><input type="text" class="form-control" maxlength="300" wire:model="raise.remarks">{!! $err('raise.remarks', 'remarks') !!}</div>
            </div>
            <div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="save" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i> Raise line rejection</button></div>
        </div>
    @else
        <div class="welcome-banner"><div>
            <h2 class="wb-title">{{ $r->lr_no }} &middot; {{ $r->part_number }}</h2>
            <p class="wb-sub">{{ $date($r->lr_date) }} &middot; {{ $r->source === 'A' ? 'Assembly '.$r->iss_no.' / '.$r->issue_no : 'Stock' }} &middot; Qty {{ $n($r->qty) }}@if ($r->batch_no) &middot; {{ $r->batch_no }}@endif &middot; by {{ $r->rejected_by_code }}</p>
            <p class="wb-sub">{{ $r->remarks }}</p>
        </div></div>
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-cart-shopping"></i>Purchase review</h2>@if ($r->purchase_on)<span class="muted">{{ $r->purchase_by_code }}, {{ $date($r->purchase_on) }}</span>@endif</div>
            <div class="card-body fgrid">
                <div class="form-group" style="grid-column:span 2"><label>Supplier *</label><select class="form-control" wire:model="purchase.supplier_id"><option value="">—</option>@foreach ($suppliers as $id => $s)<option value="{{ $id }}">{{ $s }}</option>@endforeach</select>{!! $err('supplier_id') !!}</div>
                <div class="form-group"><label>Supplier reference</label><input type="text" class="form-control" maxlength="40" wire:model="purchase.supplier_ref"></div>
                @foreach ($purchaseFields as $f => $label)<div class="form-group"><label>{{ $label }}</label><input type="number" step="any" min="0" class="form-control" wire:model="purchase.{{ $f }}"></div>@endforeach
                <div class="form-group" style="grid-column:1/-1"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="purchase.purchase_remarks"></div>
            </div>
            @can('quality.lr.purchase')<div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="savePurchase"><i class="fa-solid fa-floppy-disk"></i> Save review</button></div>@endcan
        </div>
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clipboard-check"></i>Quality decision</h2>@if ($r->qa_on)<span class="muted">{{ $r->qa_by_code }}, {{ $date($r->qa_on) }}</span>@endif</div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Quality date *</label><input type="date" class="form-control" wire:model="decision.qa_on">{!! $err('decision.qa_on', 'qa_on') !!}</div>
                @foreach ($decisionFields as $f => $label)<div class="form-group"><label>{{ $label }}</label><input type="number" step="any" min="0" class="form-control" wire:model="decision.{{ $f }}"></div>@endforeach
                @foreach ($causeFields as $f => $label)<div class="form-group"><label>Cause: {{ $label }}</label><input type="number" step="any" min="0" class="form-control" wire:model="decision.{{ $f }}"></div>@endforeach
                <div class="form-group" style="grid-column:1/-1"><label>Remarks *</label><input type="text" class="form-control" maxlength="300" wire:model="decision.qa_remarks">{!! $err('qa_remarks') !!}</div>
            </div>
            @can('quality.lr.decide')<div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="saveDecision"><i class="fa-solid fa-floppy-disk"></i> Save decision</button></div>@endcan
        </div>
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-warehouse"></i>Stores action</h2></div>
            <div class="table-wrap"><table class="list"><thead><tr><th>Decision</th><th class="num">Decided</th><th class="num">Done</th><th class="num">Pending</th><th>How</th></tr></thead><tbody>
                <tr><td>Non-returnable DC</td><td class="num">{{ $n($r->qty_nrdc) }}</td><td class="num">{{ $n($r->nrdc_entered) }}</td><td class="num">{{ $n((float) $r->qty_nrdc - (float) $r->nrdc_entered) }}</td><td>@if ((float) $r->qty_nrdc > (float) $r->nrdc_entered)<a href="{{ route('stores.dcs.create', ['type' => 'non_returnable']) }}">New DC</a>@endif</td></tr>
                <tr><td>Returnable DC</td><td class="num">{{ $n($r->qty_dc_return) }}</td><td class="num">{{ $n($r->dc_return_entered) }}</td><td class="num">{{ $n((float) $r->qty_dc_return - (float) $r->dc_return_entered) }}</td><td>@if ((float) $r->qty_dc_return > (float) $r->dc_return_entered)<a href="{{ route('stores.dcs.create', ['type' => 'returnable']) }}">New DC</a>@endif</td></tr>
                <tr><td>Scrap</td><td class="num">{{ $n($r->qty_scrap) }}</td><td class="num">{{ $n($r->scrap_entered) }}</td><td class="num">{{ $n((float) $r->qty_scrap - (float) $r->scrap_entered) }}</td>
                    <td>@if ((float) $r->qty_scrap > (float) $r->scrap_entered)@can('stores.adjust')<div class="toolbar"><input type="number" step="any" min="0" class="form-control" style="width:100px" wire:model="scrap"><button type="button" class="btn btn-outline btn-sm" wire:click="saveScrap">Scrap note</button></div>@endcan @endif</td></tr>
                <tr><td>Rework in house</td><td class="num">{{ $n($r->qty_rework) }}</td><td class="num">{{ $n($r->rework_entered) }}</td><td class="num">{{ $n((float) $r->qty_rework - (float) $r->rework_entered) }}</td><td>@if ((float) $r->qty_rework > (float) $r->rework_entered)<a href="{{ route('machineshop.srns') }}">Raise SRN against {{ $r->lr_no }}</a>@endif</td></tr>
            </tbody></table></div>
            @if ($dcs->isNotEmpty())<div class="card-footer muted">DCs: @foreach ($dcs as $d)<a href="{{ route('stores.dcs.show', $d->id) }}">{{ $d->dc_no }}</a>@if (! $loop->last), @endif @endforeach</div>@endif
        </div>
    @endif
</div>

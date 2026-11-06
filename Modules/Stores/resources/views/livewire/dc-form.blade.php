@php
    $err = fn (string $f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '';
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
@endphp
<form wire:submit="save">
    <div class="toolbar" style="margin-bottom:14px"><a href="{{ route('stores.dcs.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    @foreach (['stock', 'lines'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-truck-arrow-right"></i>New delivery challan</h2></div>
        <div class="card-body fgrid">
            <div class="form-group"><label>DC type *</label><select class="form-control" wire:model.live="type">@foreach ($types as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
            <div class="form-group"><label>DC date *</label><input type="date" class="form-control" wire:model="form.dc_date">{!! $err('form.dc_date') !!}{!! $err('dc_date') !!}</div>
            <div class="form-group" style="grid-column:span 2"><label>Supplier *</label><select class="form-control" wire:model.live="form.supplier_id"><option value="">—</option>@foreach ($suppliers as $id => $s)<option value="{{ $id }}">{{ $s }}</option>@endforeach</select>{!! $err('form.supplier_id') !!}{!! $err('supplier_id') !!}</div>
            @if (in_array($type, ['returnable', 'non_returnable'], true))
                <div class="form-group"><label>Line rejection</label><select class="form-control" wire:model.live="form.line_rejection_id"><option value="">—</option>@foreach ($rejections as $id => $lr)<option value="{{ $id }}">{{ $lr }}</option>@endforeach</select>{!! $err('line_rejection_id') !!}</div>
            @endif
            @if ($type === 'non_returnable')
                <div class="form-group"><label>Debit note number *</label><input type="text" class="form-control" maxlength="40" wire:model="form.debit_note_no">{!! $err('debit_note_no') !!}</div>
                <div class="form-group"><label>Debit note date</label><input type="date" class="form-control" wire:model="form.debit_note_date"></div>
            @endif
            @if ($type === 'subcontract')
                <div class="form-group"><label>Sub-contract PO *</label><select class="form-control" wire:model.live="form.order_id"><option value="">—</option>@foreach ($orders as $id => $po)<option value="{{ $id }}">{{ $po }}</option>@endforeach</select>{!! $err('order_id') !!}</div>
            @elseif ($type === 'rework' || ($type === 'non_returnable' && $form['line_rejection_id'] === ''))
                <div class="form-group"><label>GRN *</label><select class="form-control" wire:model.live="form.grn_id"><option value="">—</option>@foreach ($grns as $id => $g)<option value="{{ $id }}">{{ $g }}</option>@endforeach</select>{!! $err('grn_id') !!}</div>
            @endif
            <div class="form-group"><label>Transporter</label><select class="form-control" wire:model="form.transporter_id"><option value="">—</option>@foreach ($transporters as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach</select></div>
            <div class="form-group"><label>LR number</label><input type="text" class="form-control" maxlength="40" wire:model="form.lr_no"></div>
            @foreach (['cgst' => 'CGST %', 'sgst' => 'SGST %', 'igst' => 'IGST %'] as $f => $label)<div class="form-group"><label>{{ $label }}</label><input type="number" step="any" min="0" class="form-control" wire:model="form.{{ $f }}"></div>@endforeach
            <div class="form-group" style="grid-column:1/-1"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="form.remarks"></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Lines</h2>@if (in_array($type, ['returnable', 'manual'], true) && $form['line_rejection_id'] === '')<button type="button" class="btn btn-outline btn-sm" wire:click="addLine"><i class="fa-solid fa-plus"></i> Add line</button>@endif</div>
        <div class="table-wrap"><table class="list">
            @if ($type === 'manual')
                <thead><tr><th>Description *</th><th class="num">Qty *</th><th class="num">Value</th><th></th></tr></thead>
                <tbody>@foreach ($lines as $i => $l)<tr wire:key="m{{ $i }}"><td><input type="text" class="form-control" maxlength="200" wire:model="lines.{{ $i }}.description"></td><td><input type="number" step="any" class="form-control" style="width:100px;margin-left:auto" wire:model="lines.{{ $i }}.qty"></td><td><input type="number" step="any" class="form-control" style="width:120px;margin-left:auto" wire:model="lines.{{ $i }}.unit_value"></td><td><button type="button" class="btn btn-sm btn-danger" wire:click="removeLine({{ $i }})"><i class="fa-solid fa-xmark"></i></button></td></tr>@endforeach</tbody>
            @elseif ($form['line_rejection_id'] !== '')
                <thead><tr><th>Part number</th><th>Batch</th><th class="num">Available</th><th class="num">Qty *</th><th class="num">Unit value</th></tr></thead>
                <tbody>@foreach ($lines as $i => $l)<tr wire:key="l{{ $i }}"><td class="strong">{{ $l['part_number'] }}</td><td>{{ $l['batch_no'] }}</td><td class="num">{{ $n($l['free'] ?? 0) }}</td><td><input type="number" step="any" class="form-control" style="width:100px;margin-left:auto" wire:model="lines.{{ $i }}.qty"></td><td><input type="number" step="any" class="form-control" style="width:120px;margin-left:auto" wire:model="lines.{{ $i }}.unit_value"></td></tr>@endforeach</tbody>
            @elseif ($type === 'returnable')
                <thead><tr><th>Part number *</th><th>Batch / heat no</th><th class="num">Qty *</th><th class="num">Unit value</th><th></th></tr></thead>
                <tbody>@foreach ($lines as $i => $l)<tr wire:key="r{{ $i }}-{{ md5((string) $l['part_number']) }}"><td style="min-width:300px">@include('purchase::partials.combo', ['value' => (string) $l['part_number'], 'by' => 'number', 'model' => "lines.$i.part_number", 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.'])</td><td><input type="text" class="form-control" maxlength="40" wire:model="lines.{{ $i }}.batch_no"></td><td><input type="number" step="any" class="form-control" style="width:100px;margin-left:auto" wire:model="lines.{{ $i }}.qty"></td><td><input type="number" step="any" class="form-control" style="width:120px;margin-left:auto" placeholder="Stock rate" wire:model="lines.{{ $i }}.unit_value"></td><td><button type="button" class="btn btn-sm btn-danger" wire:click="removeLine({{ $i }})"><i class="fa-solid fa-xmark"></i></button></td></tr>@endforeach</tbody>
            @elseif ($type === 'subcontract')
                <thead><tr><th class="num">PO S.no</th><th>Output part</th><th>Input part *</th><th class="num">Input per output</th><th>Batch</th><th class="num">Qty sent</th><th class="num">Unit value</th></tr></thead>
                <tbody>@forelse ($lines as $i => $l)<tr wire:key="s{{ $i }}"><td class="num">{{ $l['po_line_no'] }}</td><td>{{ $l['output_part'] }}</td><td><input type="text" class="form-control" wire:model="lines.{{ $i }}.part_number"></td><td><input type="number" step="any" class="form-control" style="width:90px;margin-left:auto" wire:model="lines.{{ $i }}.input_per_output"></td><td><input type="text" class="form-control" maxlength="40" wire:model="lines.{{ $i }}.batch_no"></td><td><input type="number" step="any" class="form-control" style="width:100px;margin-left:auto" wire:model="lines.{{ $i }}.qty"></td><td><input type="number" step="any" class="form-control" style="width:110px;margin-left:auto" placeholder="Stock rate" wire:model="lines.{{ $i }}.unit_value"></td></tr>@empty<tr><td colspan="7"><div class="empty-state">Select the PO.</div></td></tr>@endforelse</tbody>
            @else
                <thead><tr><th>Part number</th><th>Batch / casting</th><th class="num">Available</th><th class="num">Qty *</th></tr></thead>
                <tbody>@forelse ($lines as $i => $l)<tr wire:key="g{{ $i }}"><td class="strong">{{ $l['part_number'] }}</td><td>{{ $l['batch_no'] }}</td><td class="num">{{ $n($l['free']) }}</td><td><input type="number" step="any" class="form-control" style="width:100px;margin-left:auto" wire:model="lines.{{ $i }}.qty"></td></tr>@empty<tr><td colspan="4"><div class="empty-state">Select the GRN.</div></td></tr>@endforelse</tbody>
            @endif
        </table></div>
    </div>
    <div class="form-actions"><a href="{{ route('stores.dcs.index') }}" class="btn btn-outline">Cancel</a><button type="submit" class="btn btn-accent" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i> Save DC</button></div>
</form>

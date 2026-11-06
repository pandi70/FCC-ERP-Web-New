@php($err = fn (string ...$fields) => collect($fields)->map(fn ($f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '')->implode(''))
<form wire:submit="save">
    <div class="toolbar" style="margin-bottom:14px"><a href="{{ route('machineshop.orders.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    @error('materials')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-gears"></i>New shop order</h2></div>
        <div class="card-body fgrid">
            <div class="form-group"><label>Order date *</label><input type="date" class="form-control" wire:model="form.order_date">{!! $err('form.order_date', 'order_date') !!}</div>
            <div class="form-group"><label>Required completion date *</label><input type="date" class="form-control" wire:model="form.req_date">{!! $err('form.req_date', 'req_date') !!}</div>
            <div class="form-group" style="grid-column:span 2" wire:key="p-{{ md5((string) $form['part_number']) }}"><label>Finish part number *</label>@include('purchase::partials.combo', ['value' => (string) $form['part_number'], 'by' => 'number', 'model' => 'form.part_number', 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.']){!! $err('part_number') !!}</div>
            <div class="form-group"><label>Quantity *</label><input type="number" step="any" min="0" class="form-control" wire:model="form.qty">{!! $err('form.qty', 'qty') !!}</div>
            <div class="form-group"><label>Serial number</label><input type="text" class="form-control" maxlength="40" wire:model="form.serial_no"></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-cubes"></i>Raw material</h2><button type="button" class="btn btn-outline btn-sm" wire:click="addMaterial"><i class="fa-solid fa-plus"></i> Add line</button></div>
        <div class="table-wrap"><table class="list"><thead><tr><th>Part number</th><th class="num">Qty</th><th></th></tr></thead>
            <tbody>@foreach ($materials as $i => $m)<tr wire:key="m{{ $i }}-{{ md5((string) $m['part_number']) }}"><td style="min-width:320px">@include('purchase::partials.combo', ['value' => (string) $m['part_number'], 'by' => 'number', 'model' => "materials.$i.part_number", 'free' => true, 'show' => 'value', 'placeholder' => 'Type part number', 'none' => 'No part number matches.'])</td>
                <td><input type="number" step="any" min="0" class="form-control" style="width:110px;margin-left:auto" wire:model="materials.{{ $i }}.qty"></td><td><button type="button" class="btn btn-sm btn-danger" wire:click="removeMaterial({{ $i }})"><i class="fa-solid fa-xmark"></i></button></td></tr>@endforeach</tbody></table></div>
    </div>
    <div class="form-actions"><a href="{{ route('machineshop.orders.index') }}" class="btn btn-outline">Cancel</a><button type="submit" class="btn btn-accent" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i> Save shop order</button></div>
</form>

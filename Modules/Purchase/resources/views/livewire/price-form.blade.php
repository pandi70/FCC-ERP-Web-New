@php
    $grid = 'display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px 16px';
    $num = fn (string $f, string $label, bool $required = false, string $step = 'any') => '<div class="form-group"><label>'.e($label).($required ? ' *' : '').'</label>'
        .'<input type="number" step="'.$step.'" class="form-control" wire:model="form.'.$f.'">'.($errors->has('form.'.$f) ? '<span class="error">'.e($errors->first('form.'.$f)).'</span>' : '').'</div>';
@endphp
<div>
    <div class="toolbar" style="margin-bottom:16px">
        <a href="{{ route('purchase.prices.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to supplier prices</a>
    </div>
    @if ($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-tags"></i>{{ $priceId ? 'Modify' : 'New' }} supplier price &amp; leadtime</h2></div>
        <div class="card-body">
            <div style="{{ $grid }};margin-bottom:12px">
                <div class="form-group" style="grid-column:span 2"><label>Supplier *</label>
                    <select class="form-control" wire:model="form.supplier_id" @disabled($priceId)><option value="">—</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                    @error('form.supplier_id')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Part number *</label>
                    <input type="text" class="form-control" wire:model.live.debounce.500ms="form.part_number" @disabled($priceId)>
                    @if ($partRow)<small class="muted">{{ $partRow->description }}</small>@elseif (($form['part_number'] ?? '') !== '')<small class="error">Not in the part number master</small>@endif
                    @error('form.part_number')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label>Currency *</label>
                    <select class="form-control" wire:model="form.currency_id">@foreach ($currencies as $id => $c)<option value="{{ $id }}">{{ $c }}</option>@endforeach</select></div>
            </div>
            <div style="{{ $grid }};margin-bottom:12px">
                {!! $num('unit_price', 'Unit price', true) !!}
                {!! $num('mc_price', 'M/C price') !!}
                {!! $num('hss_price', 'HSS price') !!}
                {!! $num('weight', 'Weight (kg)') !!}
                {!! $num('rate_per_kg', 'Rate / kg') !!}
                <div class="form-group"><label>Pattern no.</label><input type="text" class="form-control" maxlength="40" wire:model="form.pattern_no"></div>
                {!! $num('lead_time_days', 'Lead time (days)', false, '1') !!}
                {!! $num('pouring_lead_days', 'Pouring lead time (days)', false, '1') !!}
                {!! $num('transit_lead_days', 'Transit lead time (days)', false, '1') !!}
            </div>
            <div style="{{ $grid }}">
                <div class="form-group"><label>Effective from</label><input type="date" class="form-control" wire:model="form.effective_from"></div>
                <div class="form-group"><label>Quote ref</label><input type="text" class="form-control" maxlength="50" wire:model="form.quote_ref"></div>
                <div class="form-group"><label>Quote date</label><input type="date" class="form-control" wire:model="form.quote_date"></div>
                <div class="form-group"><label>Valid till</label><input type="date" class="form-control" wire:model="form.valid_till">@error('form.valid_till')<span class="error">{{ $message }}</span>@enderror</div>
            </div>
        </div>
    </div>
    <div class="toolbar" style="justify-content:flex-end;margin-top:12px">
        <a href="{{ route('purchase.prices.index') }}" class="btn btn-outline">Cancel</a>
        <button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button>
    </div>
</div>

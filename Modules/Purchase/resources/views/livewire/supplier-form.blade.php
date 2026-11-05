@php
    $grid = 'display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:12px 16px';
    $ro = $readOnly;
    $input = fn (string $field, string $label, int $max = 100, string $type = 'text', bool $required = false, string $span = '') =>
        '<div class="form-group"'.($span ? ' style="grid-column:'.$span.'"' : '').'><label>'.e($label).($required ? ' *' : '').'</label>'
        .'<input type="'.$type.'" class="form-control" '.($type === 'text' ? 'maxlength="'.$max.'" ' : 'step="any" ').'wire:model="form.'.$field.'"'.($ro ? ' disabled' : '').'>'
        .($errors->has('form.'.$field) ? '<span class="error">'.e($errors->first('form.'.$field)).'</span>' : '').'</div>';
    $select = fn (string $field, string $label, array $options) =>
        '<div class="form-group"><label>'.e($label).'</label><select class="form-control" wire:model="form.'.$field.'"'.($ro ? ' disabled' : '').'><option value="">—</option>'
        .collect($options)->map(fn ($n, $v) => '<option value="'.e($v).'">'.e($n).'</option>')->implode('').'</select></div>';
@endphp
<div x-data="{ tab: 'basic' }">
    <div class="toolbar" style="margin-bottom:16px;justify-content:space-between">
        <a href="{{ route('purchase.suppliers.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to suppliers</a>
        @if ($supplier)<span class="badge badge-gray" style="font-size:.85rem">Supplier code {{ $supplier->code }}</span>@endif
    </div>
    @if (session('status'))<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif

    <div class="card">
        <div class="card-header" style="gap:6px;justify-content:flex-start;flex-wrap:wrap">
            @foreach (['basic' => 'Basic details', 'address' => 'Address & communication', 'contacts' => 'Contacts', 'terms' => 'Commercial terms', 'bank' => 'Statutory & banking'] as $k => $label)
                <button type="button" class="btn btn-sm" x-on:click="tab = '{{ $k }}'" :class="tab === '{{ $k }}' ? 'btn-accent' : 'btn-outline'">{{ $label }}</button>
            @endforeach
        </div>
        <div class="card-body">
            <div x-show="tab === 'basic'" style="{{ $grid }}">
                {!! $input('name', 'Supplier name', 150, 'text', true, '1/-1') !!}
                {!! $select('classification', 'Supplier class *', config('fcc_purchase.supplier_classes')) !!}
                {!! $select('status', 'Status *', config('fcc_purchase.supplier_statuses')) !!}
                {!! $input('min_order_value', 'Minimum order value', 0, 'number') !!}
                {!! $input('last_audit_date', 'Last audit date', 0, 'date') !!}
                {!! $input('scope', 'Supplier scope', 255, 'text', false, '1/-1') !!}
                <div class="toolbar" style="grid-column:1/-1">
                    <label class="form-check"><input type="checkbox" wire:model="form.is_approved" @disabled($ro)> <span>Approved supplier</span></label>
                    <label class="form-check"><input type="checkbox" wire:model="form.is_inactive" @disabled($ro)> <span>Inactive</span></label>
                    <label class="form-check"><input type="checkbox" wire:model="form.end_user_details_required" @disabled($ro)> <span>End user details required on POs</span></label>
                </div>
            </div>
            <div x-show="tab === 'address'" x-cloak style="{{ $grid }}">
                {!! $input('address', 'Address', 255, 'text', true, '1/-1') !!}
                {!! $input('city', 'Location / city', 60, 'text', true) !!}
                {!! $input('state', 'State', 60) !!}
                {!! $input('country', 'Country', 40) !!}
                {!! $input('pincode', 'Pincode', 10) !!}
                {!! $input('phone', 'Phone', 40) !!}
                {!! $input('mobile', 'Mobile', 40) !!}
                {!! $input('email', 'Email', 150) !!}
                {!! $input('website', 'Website', 150) !!}
            </div>
            <div x-show="tab === 'contacts'" x-cloak>
                <table class="list">
                    <thead><tr><th>Name *</th><th>Designation</th><th>Mobile</th><th>Email</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($contacts as $i => $c)
                        <tr wire:key="c-{{ $i }}">
                            @foreach (['name', 'designation', 'mobile', 'email'] as $f)
                                <td><input type="text" class="form-control" wire:model="contacts.{{ $i }}.{{ $f }}" @disabled($ro)>@error("contacts.$i.$f")<span class="error">{{ $message }}</span>@enderror</td>
                            @endforeach
                            <td>@unless ($ro)<button type="button" class="btn btn-sm btn-outline" wire:click="removeContact({{ $i }})" title="Remove contact"><i class="fa-solid fa-xmark"></i></button>@endunless</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @error('contacts')<span class="error">{{ $message }}</span>@enderror
                @unless ($ro)<button type="button" class="btn btn-outline btn-sm" style="margin-top:8px" wire:click="addContact"><i class="fa-solid fa-plus"></i> Add contact</button>@endunless
            </div>
            <div x-show="tab === 'terms'" x-cloak style="{{ $grid }}">
                {!! $select('price_basis_id', 'Price basis', $priceBases) !!}
                {!! $input('price_basis_location', 'Price basis location', 40) !!}
                {!! $select('payment_terms_id', 'Payment terms', $paymentTerms) !!}
                {!! $select('insurance_id', 'Insurance', $charges) !!}
                {!! $select('freight_id', 'Freight', $charges) !!}
                {!! $select('packing_id', 'Packing & carriage', $charges) !!}
                {!! $input('freight_forwarder', 'Freight forwarder', 60) !!}
                {!! $input('place_of_delivery', 'Place of delivery', 60) !!}
                {!! $input('cgst', 'CGST %', 0, 'number') !!}
                {!! $input('sgst', 'SGST %', 0, 'number') !!}
                {!! $input('igst', 'IGST %', 0, 'number') !!}
                {!! $input('despatch_instruction', 'Despatch instruction', 150, 'text', false, '1/-1') !!}
                {!! $input('special_instruction', 'Special instruction', 150, 'text', false, '1/-1') !!}
            </div>
            <div x-show="tab === 'bank'" x-cloak style="{{ $grid }}">
                {!! $input('gst_no', 'GST no', 20) !!}
                {!! $input('pan_no', 'PAN no', 12) !!}
                {!! $input('cin_no', 'CIN no', 25) !!}
                {!! $input('hsn_code', 'HSN code', 20) !!}
                {!! $input('bank_name', 'Bank name', 100) !!}
                {!! $input('account_no', 'Account no', 40) !!}
                {!! $input('account_type', 'Type of account', 30) !!}
                {!! $input('ifsc_code', 'IFSC code', 20) !!}
                {!! $input('swift_code', 'Swift code', 20) !!}
                {!! $input('bank_address', 'Bank address', 255, 'text', false, '1/-1') !!}
            </div>
        </div>
    </div>
    @unless ($ro)
        <div class="toolbar" style="justify-content:flex-end;margin-top:12px">
            <a href="{{ route('purchase.suppliers.index') }}" class="btn btn-outline">Cancel</a>
            <button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save{{ $supplier ? '' : ' (code is given from the name)' }}</button>
        </div>
    @endunless
</div>

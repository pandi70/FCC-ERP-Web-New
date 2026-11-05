<form wire:submit="save">
    <div style="margin-bottom:16px">
        <a href="{{ route('core.customers.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to customers</a>
    </div>

    @if ($readOnly)
        <div class="alert alert-info"><i class="fa-solid fa-eye"></i> You can view this customer but not change it.</div>
    @endif

    <fieldset @disabled($readOnly) style="border:0">
        <div class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-building"></i>{{ $code ? "Customer {$code}" : 'New customer' }}</h2>
                @if (! $code)
                    <span class="muted">The customer code is given automatically when you save.</span>
                @endif
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group wide">
                        <label class="form-label">Company name *</label>
                        <input type="text" class="form-control" wire:model="form.company_name">
                        @error('form.company_name') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group wide">
                        <label class="form-label">Address line 1</label>
                        <input type="text" class="form-control" wire:model="form.address1">
                        @error('form.address1') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group wide">
                        <label class="form-label">Address line 2</label>
                        <input type="text" class="form-control" wire:model="form.address2">
                        @error('form.address2') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    @foreach (['city' => 'City', 'state' => 'State', 'pincode' => 'PIN code', 'country' => 'Country',
                               'phone1' => 'Phone 1', 'phone2' => 'Phone 2', 'fax' => 'Fax', 'email' => 'Email',
                               'website' => 'Website', 'category' => 'Category', 'pan' => 'PAN', 'gst' => 'GST number'] as $field => $label)
                        <div class="form-group">
                            <label class="form-label">{{ $label }}</label>
                            <input type="text" class="form-control" wire:model="form.{{ $field }}">
                            @error('form.'.$field) <span class="error">{{ $message }}</span> @enderror
                        </div>
                    @endforeach
                    <div class="form-group">
                        <label class="form-label">Customer since</label>
                        <input type="date" class="form-control" wire:model="form.customer_since">
                        @error('form.customer_since') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group" style="align-self:end">
                        <label class="form-check"><input type="checkbox" wire:model="form.is_active"> <span>Active customer</span></label>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-address-book"></i>Contact persons</h2>
                @unless ($readOnly)
                    <button type="button" class="btn btn-outline btn-sm" wire:click="addContact"><i class="fa-solid fa-plus"></i> Add contact</button>
                @endunless
            </div>
            <div class="table-wrap">
                <table class="list">
                    <thead>
                    <tr><th>Name *</th><th>Designation</th><th>Email</th><th>Phone</th><th></th></tr>
                    </thead>
                    <tbody>
                    @forelse ($contacts as $i => $contact)
                        <tr wire:key="contact-{{ $i }}">
                            <td>
                                <input type="text" class="form-control" wire:model="contacts.{{ $i }}.name">
                                @error('contacts.'.$i.'.name') <span class="error">{{ $message }}</span> @enderror
                            </td>
                            <td><input type="text" class="form-control" wire:model="contacts.{{ $i }}.designation"></td>
                            <td>
                                <input type="text" class="form-control" wire:model="contacts.{{ $i }}.email">
                                @error('contacts.'.$i.'.email') <span class="error">{{ $message }}</span> @enderror
                            </td>
                            <td><input type="text" class="form-control" wire:model="contacts.{{ $i }}.phone"></td>
                            <td class="num">
                                @unless ($readOnly)
                                    <button type="button" class="btn btn-sm btn-danger" wire:click="removeContact({{ $i }})" title="Remove"><i class="fa-solid fa-trash"></i></button>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted" style="text-align:center;padding:24px">No contacts.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </fieldset>

    <div class="form-actions">
        <a href="{{ route('core.customers.index') }}" class="btn btn-outline">Cancel</a>
        @unless ($readOnly)
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save customer</button>
        @endunless
    </div>
</form>

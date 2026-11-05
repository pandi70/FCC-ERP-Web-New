<form wire:submit="save">
    <div style="margin-bottom:16px">
        <a href="{{ route('sales.quote-customers.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to quote customers</a>
    </div>
    @if ($readOnly)
        <div class="alert alert-info"><i class="fa-solid fa-eye"></i> View mode.</div>
    @endif
    @error('contacts') <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div> @enderror

    <fieldset @disabled($readOnly) style="border:0">
        <div class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-address-card"></i>{{ $qc ? "Quote customer {$qc->code}" : 'New quote customer' }}</h2>
                @if ($qc?->customer)
                    <span class="badge badge-green">Registered as customer {{ $qc->customer->code }}</span>
                @elseif (! $qc)
                    <span class="muted">The code (e.g. L1-0001) is made from the customer type when you save.</span>
                @endif
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Quote customer name *</label>
                        <input type="text" class="form-control" wire:model="form.name">
                        @error('form.name') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Location *</label>
                        <input type="text" class="form-control" wire:model="form.location">
                        @error('form.location') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Customer category *</label>
                        <select class="form-control" wire:model.live="form.category_id" @disabled($qc !== null)>
                            <option value="">— select —</option>
                            @foreach ($categories as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                        @error('form.category_id') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Customer type *</label>
                        <select class="form-control" wire:model="form.customer_type_id">
                            <option value="">{{ $types === [] ? '— choose the category first —' : '— select —' }}</option>
                            @foreach ($types as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                        @error('form.customer_type_id') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Export / domestic</label>
                        <select class="form-control" wire:model="form.trade_type_id">
                            <option value="">—</option>
                            @foreach ($tradeTypes as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Industry segment</label>
                        <select class="form-control" wire:model="form.industry_id">
                            <option value="">—</option>
                            @foreach ($industries as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Geographic location</label>
                        <select class="form-control" wire:model="form.geo_location_id">
                            <option value="">—</option>
                            @foreach ($geoLocations as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                    </div>
                    <div class="form-group" style="align-self:end">
                        <label class="form-check"><input type="checkbox" wire:model="form.is_active"> <span>Active</span></label>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-address-book"></i>Contact persons (at least one)</h2>
                @unless ($readOnly)
                    <button type="button" class="btn btn-outline btn-sm" wire:click="addContact"><i class="fa-solid fa-plus"></i> Add contact</button>
                @endunless
            </div>
            <div class="table-wrap">
                <table class="list">
                    <thead><tr><th>Contact person *</th><th>Designation</th><th>Mobile</th><th>Email</th><th>Function</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($contacts as $i => $c)
                        <tr wire:key="qcc-{{ $i }}">
                            <td><input type="text" class="form-control" wire:model="contacts.{{ $i }}.name">@error("contacts.$i.name") <span class="error">{{ $message }}</span> @enderror</td>
                            <td><input type="text" class="form-control" wire:model="contacts.{{ $i }}.designation"></td>
                            <td><input type="text" class="form-control" wire:model="contacts.{{ $i }}.mobile"></td>
                            <td><input type="text" class="form-control" wire:model="contacts.{{ $i }}.email">@error("contacts.$i.email") <span class="error">{{ $message }}</span> @enderror</td>
                            <td><input type="text" class="form-control" wire:model="contacts.{{ $i }}.function"></td>
                            <td>@unless ($readOnly)<button type="button" class="btn btn-sm btn-danger" wire:click="removeContact({{ $i }})"><i class="fa-solid fa-trash"></i></button>@endunless</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted" style="text-align:center;padding:20px">No contacts.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </fieldset>

    @unless ($readOnly)
        <div class="form-actions">
            <a href="{{ route('sales.quote-customers.index') }}" class="btn btn-outline">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ $qc ? 'Modify' : 'Save' }}</button>
        </div>
    @endunless
</form>

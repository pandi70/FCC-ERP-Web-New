<form wire:submit="save">
    <div style="margin-bottom:16px">
        <a href="{{ route('core.users.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to users</a>
    </div>

    <div class="card" style="max-width:900px">
        <div class="card-header"><h2><i class="fa-solid fa-user"></i>{{ $userId ? "Edit user {$username}" : 'New user' }}</h2></div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label">Username *</label>
                    <input type="text" class="form-control" wire:model="username" autocomplete="off">
                    @error('username') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div class="form-group">
                    <label class="form-label">Full name *</label>
                    <input type="text" class="form-control" wire:model="name">
                    @error('name') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div class="form-group">
                    <label class="form-label">Employee code</label>
                    <input type="text" class="form-control" wire:model="empcode">
                    @error('empcode') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" wire:model="email">
                    @error('email') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div class="form-group">
                    <label class="form-label">{{ $userId ? 'New password (leave blank to keep)' : 'Password *' }}</label>
                    <input type="password" class="form-control" wire:model="password" autocomplete="new-password">
                    @error('password') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div class="form-group">
                    <label class="form-label">Default unit</label>
                    <select class="form-control" wire:model="default_unit">
                        <option value="">—</option>
                        @foreach ($units as $id => $unitName)
                            <option value="{{ $id }}">{{ $unitName }}</option>
                        @endforeach
                    </select>
                    @error('default_unit') <span class="error">{{ $message }}</span> @enderror
                </div>
            </div>
            <label class="form-check"><input type="checkbox" wire:model="is_active"> <span>Account active (user can sign in)</span></label>
        </div>
    </div>

    <div class="card" style="max-width:900px">
        <div class="card-header"><h2><i class="fa-solid fa-user-shield"></i>Roles</h2></div>
        <div class="card-body">
            @forelse ($allRoles as $role)
                <label class="form-check"><input type="checkbox" wire:model="roles" value="{{ $role }}"> <span>{{ $role }}</span></label>
            @empty
                <p class="muted">No roles yet. Create roles first.</p>
            @endforelse
            @error('roles') <span class="error">{{ $message }}</span> @enderror
        </div>
    </div>

    <div class="form-actions" style="max-width:900px">
        <a href="{{ route('core.users.index') }}" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save user</button>
    </div>
</form>

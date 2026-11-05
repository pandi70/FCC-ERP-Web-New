<div class="split">
    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-user-shield"></i>Roles</h2>
            <button type="button" class="btn btn-outline btn-sm" wire:click="newRole"><i class="fa-solid fa-plus"></i> New</button>
        </div>
        @foreach ($roles as $role)
            <button type="button" wire:key="role-{{ $role->id }}" wire:click="select({{ $role->id }})" @class(['role-link', 'active' => $roleId === $role->id])>
                <span>{{ $role->name }}</span>
                <span class="badge badge-gray">{{ $role->users_count }} {{ str('user')->plural($role->users_count) }}</span>
            </button>
        @endforeach
    </div>

    <form class="card" wire:submit="save">
        <div class="card-header">
            <h2>{{ $roleId ? "Role: {$name}" : 'New role' }}</h2>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save role</button>
        </div>
        <div class="card-body">
            @if (session('status'))
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</div>
            @endif

            <div class="form-group" style="max-width:360px">
                <label class="form-label">Role name *</label>
                <input type="text" class="form-control" wire:model="name">
                @error('name') <span class="error">{{ $message }}</span> @enderror
            </div>

            @if ($isAdminRole)
                <div class="alert alert-info"><i class="fa-solid fa-circle-info"></i> The Administrator role always has every permission.</div>
            @endif

            @foreach ($catalogue as $module => $perms)
                <div class="perm-group">
                    <h3>{{ $module === 'core' ? 'Masters & Administration' : ($module === 'sales' ? 'App Engg & Contracts' : ucfirst($module)) }}</h3>
                    <div class="perm-grid">
                        @foreach ($perms as $permission => $label)
                            <label class="form-check">
                                <input type="checkbox" wire:model="permissions" value="{{ $permission }}">
                                <span>{{ $label }} <code>{{ $permission }}</code></span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
            @error('permissions.*') <span class="error">{{ $message }}</span> @enderror
        </div>
    </form>
</div>

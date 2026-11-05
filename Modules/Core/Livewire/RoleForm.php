<?php

namespace Modules\Core\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Roles screen: pick a role on the left, tick its permissions on the right.
 * Permission names come from each module's config/permissions.php.
 */
class RoleForm extends Component
{
    #[Url]
    public ?int $roleId = null;

    public string $name = '';

    /** @var array<int, string> */
    public array $permissions = [];

    public function mount(): void
    {
        Gate::authorize('core.roles.manage');
        $this->roleId ? $this->select($this->roleId) : $this->newRole();
    }

    public function select(int $id): void
    {
        $role = Role::findOrFail($id);
        $this->roleId = $role->id;
        $this->name = $role->name;
        $this->permissions = $role->permissions->pluck('name')->all();
        $this->resetValidation();
    }

    public function newRole(): void
    {
        $this->roleId = null;
        $this->name = '';
        $this->permissions = [];
        $this->resetValidation();
    }

    public function save(): void
    {
        Gate::authorize('core.roles.manage');

        $known = collect(config('fcc_permissions', []))->flatMap(fn ($perms) => array_keys($perms))->all();

        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($this->roleId)],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in($known)],
        ]);

        $role = $this->roleId ? Role::findOrFail($this->roleId) : new Role(['guard_name' => 'web']);

        if ($role->exists && $role->name === config('fcc.admin_role') && $data['name'] !== $role->name) {
            $this->addError('name', 'The Administrator role cannot be renamed.');

            return;
        }

        $role->name = $data['name'];
        $role->save();

        foreach ($data['permissions'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $role->syncPermissions($data['permissions']);

        $this->roleId = $role->id;
        session()->flash('status', "Role {$role->name} saved.");
    }

    public function render(): View
    {
        return view('core::livewire.role-form', [
            'roles' => Role::query()->withCount('users')->orderBy('name')->get(),
            'catalogue' => config('fcc_permissions', []),
            'isAdminRole' => $this->name === config('fcc.admin_role'),
        ]);
    }
}

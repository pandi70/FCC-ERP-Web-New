<?php

namespace Modules\Core\Livewire;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class UserForm extends Component
{
    public ?int $userId = null;

    public string $username = '';

    public string $name = '';

    public string $empcode = '';

    public string $email = '';

    public string $password = '';

    public bool $is_active = true;

    public string $default_unit = '';

    /** @var array<int, string> */
    public array $roles = [];

    public function mount(?User $user = null): void
    {
        Gate::authorize('core.users.manage');

        if ($user !== null && $user->exists) {
            $this->userId = $user->id;
            $this->username = $user->username;
            $this->name = $user->name;
            $this->empcode = (string) $user->empcode;
            $this->email = (string) $user->email;
            $this->is_active = $user->is_active;
            $this->default_unit = (string) $user->default_unit;
            $this->roles = $user->roles->pluck('name')->all();
        }
    }

    public function save()
    {
        Gate::authorize('core.users.manage');

        $data = $this->validate([
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users')->ignore($this->userId)],
            'name' => ['required', 'string', 'max:255'],
            'empcode' => ['nullable', 'string', 'max:20', Rule::unique('users')->ignore($this->userId)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users')->ignore($this->userId)],
            'password' => [$this->userId ? 'nullable' : 'required', Password::min(8)->letters()->numbers()],
            'is_active' => ['boolean'],
            'default_unit' => ['nullable', 'integer', Rule::in(array_keys(config('fcc.units')))],
            'roles' => ['array'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
        ]);

        // Never let an administrator lock themselves out.
        if ($this->userId === auth()->id() && (! $data['is_active'] || ! in_array(config('fcc.admin_role'), $data['roles'], true))
            && auth()->user()->hasRole(config('fcc.admin_role'))) {
            $this->addError('roles', 'You cannot disable your own account or remove your own Administrator role.');

            return null;
        }

        DB::transaction(function () use ($data) {
            $user = $this->userId ? User::findOrFail($this->userId) : new User;
            $user->fill([
                'username' => $data['username'],
                'name' => $data['name'],
                'empcode' => $data['empcode'] ?: null,
                'email' => $data['email'] ?: null,
                'is_active' => $data['is_active'],
                'default_unit' => $data['default_unit'] === null || $data['default_unit'] === '' ? null : (int) $data['default_unit'],
            ]);
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();
            $user->syncRoles($data['roles']);
        });

        session()->flash('status', "User {$data['username']} saved.");

        return $this->redirectRoute('core.users.index');
    }

    public function render(): View
    {
        return view('core::livewire.user-form', [
            'allRoles' => Role::query()->orderBy('name')->pluck('name'),
            'units' => config('fcc.units'),
        ]);
    }
}

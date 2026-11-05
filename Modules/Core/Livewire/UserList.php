<?php

namespace Modules\Core\Livewire;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class UserList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('core.users.manage');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $term = trim($this->search);

        $users = User::query()
            ->with('roles')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('username', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%")
                ->orWhere('empcode', 'like', "%{$term}%")))
            ->orderBy('name')
            ->paginate(25);

        return view('core::livewire.user-list', ['users' => $users, 'units' => config('fcc.units')]);
    }
}

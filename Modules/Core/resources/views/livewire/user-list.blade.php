<div class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-users"></i>Users ({{ number_format($users->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Search username, name or employee code">
            </div>
            <a href="{{ route('core.users.create') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-user-plus"></i> New user</a>
        </div>
    </div>

    <div class="table-wrap">
        <table class="list">
            <thead>
            <tr><th>User</th><th>Emp. code</th><th>Roles</th><th>Last login</th><th>Status</th><th class="num">Actions</th></tr>
            </thead>
            <tbody>
            @forelse ($users as $user)
                <tr wire:key="user-{{ $user->id }}">
                    <td>
                        <div style="display:flex;align-items:center;gap:10px">
                            <span class="t-avatar">{{ strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                            <div>
                                <div class="strong">{{ $user->name }}</div>
                                <small class="muted">{{ $user->username }}</small>
                            </div>
                        </div>
                    </td>
                    <td>{{ $user->empcode ?? '—' }}</td>
                    <td>
                        @forelse ($user->roles as $role)
                            <span class="badge badge-blue">{{ $role->name }}</span>
                        @empty
                            <span class="muted">—</span>
                        @endforelse
                    </td>
                    <td>{{ $user->last_login_at?->format('d-m-Y H:i') ?? 'Never' }}</td>
                    <td>
                        @if ($user->is_active)
                            <span class="badge badge-green">Active</span>
                        @else
                            <span class="badge badge-red">Disabled</span>
                        @endif
                    </td>
                    <td class="num"><a href="{{ route('core.users.edit', $user) }}" class="btn btn-sm btn-edit" title="Edit"><i class="fa-solid fa-pen-to-square"></i></a></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="empty-state"><i class="fa-solid fa-users"></i>No users found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($users->hasPages())
        <div class="pager">{{ $users->links('partials.pager') }}</div>
    @endif
</div>

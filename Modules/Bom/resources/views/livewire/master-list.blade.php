@php
    $statusBadge = ['approved' => ['badge-green', 'Approved'], 'awaiting' => ['badge-blue', 'Awaiting approval'], 'returned' => ['badge-red', 'Returned for correction'], 'draft' => ['badge-gray', 'Draft']];
    $approval = $def['approval'] ?? false;
    $canEdit = in_array($master, \Modules\Bom\Livewire\MasterForm::EDITABLE, true) && Gate::allows('bom.masters.update');
@endphp
<div class="card">
    <div class="card-header">
        <h2><i class="{{ $def['icon'] }}"></i>{{ $def['label'] }} ({{ number_format($rows->total()) }})</h2>
        <div class="toolbar">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.400ms="search" placeholder="Search {{ strtolower($def['label']) }}">
            </div>
            @if ($approval)
                <select class="form-control" wire:model.live="status">
                    <option value="">All ({{ number_format(array_sum($counts)) }})</option>
                    @foreach ($statusBadge as $key => [$badge, $label])
                        <option value="{{ $key }}">{{ $label }} ({{ number_format($counts[$key] ?? 0) }})</option>
                    @endforeach
                </select>
            @endif
            @if ($master === 'reference')
                <select class="form-control" wire:model.live="list">
                    <option value="">All lists</option>
                    @foreach ($def['lists'] as $key => $l)<option value="{{ $key }}">{{ $l[0] }}</option>@endforeach
                </select>
            @endif
            @if ($approval)
                @can('bom.masters.approve')
                    <a href="{{ route('bom.approvals', ['master' => $master]) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-stamp"></i> Approval
                        <span class="badge {{ ($counts['awaiting'] ?? 0) ? 'badge-red' : 'badge-gray' }}">{{ number_format($counts['awaiting'] ?? 0) }}</span></a>
                @endcan
            @endif
            @if ($master !== 'reference')
                @can('bom.masters.create')
                    <a href="{{ route('bom.create', $master) }}" class="btn btn-accent btn-sm"><i class="fa-solid fa-plus"></i> New</a>
                @endcan
            @endif
        </div>
    </div>
    <div class="table-wrap">
        <table class="list">
            <thead><tr>@foreach ($columns as $label)<th>{{ $label }}</th>@endforeach @if ($approval)<th>Status</th>@endif @if ($canEdit)<th class="num">Actions</th>@endif</tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr wire:key="r-{{ $row->id }}">
                    @foreach (array_keys($columns) as $i => $column)
                        <td @class(['strong' => $i === 0]) style="{{ $i === 0 ? 'white-space:nowrap' : '' }}">
                            @if ($i === 0 && $master !== 'reference')
                                <a href="{{ route('bom.show', ['master' => $master, 'id' => $row->id]) }}">{{ $row->{$column} }}</a>
                            @elseif ($master === 'reference' && $column === 'list')
                                {{ $def['lists'][$row->list][0] ?? $row->list }}
                            @else
                                {{ \Illuminate\Support\Str::limit((string) $row->{$column}, 90) }}
                            @endif
                        </td>
                    @endforeach
                    @if ($approval)
                        <td><span class="badge {{ $statusBadge[$row->approval_status][0] ?? 'badge-gray' }}">{{ $statusBadge[$row->approval_status][1] ?? $row->approval_status }}</span></td>
                    @endif
                    @if ($canEdit)
                        <td class="num" style="white-space:nowrap">
                            <a href="{{ route('bom.show', ['master' => $master, 'id' => $row->id]) }}" class="btn btn-sm btn-outline" title="View"><i class="fa-solid fa-eye"></i></a>
                            <a href="{{ route('bom.edit', ['master' => $master, 'id' => $row->id]) }}" class="btn btn-sm btn-edit"
                               title="Modify{{ $approval && $row->approval_status === 'approved' ? ' (goes back for approval)' : '' }}"><i class="fa-solid fa-pen-to-square"></i></a>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + ($approval ? 1 : 0) + ($canEdit ? 1 : 0) }}"><div class="empty-state"><i class="{{ $def['icon'] }}"></i>
                    @if ($total === 0)
                        No {{ strtolower($def['label']) }} yet.
                    @else
                        Nothing matches the search.
                    @endif
                </div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($rows->hasPages())
        <div class="pager">{{ $rows->links('partials.pager') }}</div>
    @endif
</div>

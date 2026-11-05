<div>
    @if ($notice)
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>
    @endif
    @if ($problems)
        <div class="alert alert-danger" style="display:block"><ul style="margin-left:18px">@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul></div>
    @endif

    <div class="toolbar" style="margin-bottom:14px;flex-wrap:wrap">
        @foreach ($masters as $key => $m)
            <button type="button" wire:click="$set('master', '{{ $key }}')" @class(['btn btn-sm', 'btn-accent' => $master === $key, 'btn-outline' => $master !== $key])>
                <i class="{{ $m['icon'] }}"></i> {{ $m['label'] }}
                <span class="badge {{ $counts[$key] ? 'badge-red' : 'badge-gray' }}" style="margin-left:4px">{{ number_format($counts[$key]) }}</span>
            </button>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-stamp"></i>{{ $def['label'] }} awaiting approval ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" class="form-control" wire:model.live.debounce.400ms="search" placeholder="Search {{ strtolower($def['label']) }}">
                </div>
                <button type="button" class="btn btn-accent btn-sm" wire:click="approveSelected" @disabled($selected === [])
                        wire:confirm="Approve the {{ count($selected) }} selected record(s)?"><i class="fa-solid fa-check-double"></i> Approve selected ({{ count($selected) }})</button>
                <a href="{{ route('bom.'.$master) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-list"></i> All {{ strtolower($def['label']) }}</a>
            </div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr>
                    <th style="width:32px"></th>
                    @foreach ($columns as $label)<th>{{ $label }}</th>@endforeach
                    <th>Issued by</th><th class="num">Actions</th>
                </tr></thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr wire:key="a-{{ $master }}-{{ $row->id }}">
                        <td><input type="checkbox" wire:model.live="selected" value="{{ $row->id }}" aria-label="Select"></td>
                        @foreach (array_keys($columns) as $i => $column)
                            <td @class(['strong' => $i === 0]) style="{{ $i === 0 ? 'white-space:nowrap' : '' }}">
                                @if ($i === 0)
                                    <a href="{{ route('bom.show', ['master' => $master, 'id' => $row->id]) }}">{{ $row->{$column} }}</a>
                                @else
                                    {{ \Illuminate\Support\Str::limit((string) $row->{$column}, 70) }}
                                @endif
                            </td>
                        @endforeach
                        <td style="white-space:nowrap">{{ $row->modified_by_code ?? $row->created_by_code }}
                            <span class="muted">{{ ($row->legacy_modified_at ?? $row->legacy_created_at) ? \Illuminate\Support\Carbon::parse($row->legacy_modified_at ?? $row->legacy_created_at)->format('d-m-Y') : '' }}</span></td>
                        <td class="num" style="white-space:nowrap">
                            <a href="{{ route('bom.show', ['master' => $master, 'id' => $row->id]) }}" class="btn btn-sm btn-outline" title="View"><i class="fa-solid fa-eye"></i></a>
                            <button type="button" class="btn btn-sm btn-outline" wire:click="startReturn({{ $row->id }})" title="Return for correction"><i class="fa-solid fa-rotate-left"></i></button>
                            <button type="button" class="btn btn-sm btn-accent" wire:click="approve({{ $row->id }})" title="Approve"><i class="fa-solid fa-check"></i> Approve</button>
                        </td>
                    </tr>
                    @if ($returning === $row->id)
                        <tr wire:key="r-{{ $master }}-{{ $row->id }}">
                            <td></td>
                            <td colspan="{{ count($columns) + 2 }}">
                                <div class="toolbar" style="align-items:flex-start">
                                    <div style="flex:1">
                                        <input type="text" class="form-control" wire:model="reason" placeholder="Reason for correction" autofocus>
                                        @error('reason')<span class="error">{{ $message }}</span>@enderror
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline" wire:click="$set('returning', null)">Cancel</button>
                                    <button type="button" class="btn btn-sm btn-edit" wire:click="confirmReturn"><i class="fa-solid fa-rotate-left"></i> Return for correction</button>
                                </div>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="{{ count($columns) + 3 }}"><div class="empty-state"><i class="fa-solid fa-circle-check"></i>Nothing is awaiting approval.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())
            <div class="pager">{{ $rows->links('partials.pager') }}</div>
        @endif
    </div>
</div>

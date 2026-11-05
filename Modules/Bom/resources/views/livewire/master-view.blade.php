@php
    $statusBadge = ['approved' => ['badge-green', 'Approved'], 'awaiting' => ['badge-blue', 'Awaiting approval'], 'returned' => ['badge-red', 'Returned for correction'], 'draft' => ['badge-gray', 'Draft']];
    $approval = $def['approval'] ?? false;
    $keyColumn = isset($def['group']) ? $def['group'][0] : $def['key'][0];
    $value = function ($v) {
        if ($v === null || $v === '') {
            return '—';
        }

        return is_bool($v) ? ($v ? 'Yes' : 'No') : $v;
    };
    $skip = ['id', 'extra', 'created_at', 'updated_at', 'approval_status', 'return_reason', 'approved_by', 'approved_at'];
@endphp
<div>
    <div class="toolbar" style="margin-bottom:16px;justify-content:space-between">
        <a href="{{ route('bom.'.$master) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to {{ strtolower($def['label']) }}</a>
        @can('bom.masters.update')
            <a href="{{ route('bom.edit', ['master' => $master, 'id' => $record->id]) }}" class="btn btn-edit btn-sm"><i class="fa-solid fa-pen-to-square"></i>
                Modify{{ ($def['approval'] ?? false) && $record->approval_status === 'approved' ? ' (goes back for approval)' : '' }}</a>
        @endcan
    </div>
    @if (session('status'))
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</div>
    @endif

    @if ($notice)
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>
    @endif
    @foreach (['approval', 'reason'] as $key)
        @error($key) <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div> @enderror
    @endforeach

    <div class="welcome-banner">
        <div>
            <h2 class="wb-title">{{ $def['singular'] }} {{ $record->{$keyColumn} }}</h2>
            @php
                $parent = $record->parent_part_number ?? null;
            @endphp
            <p class="wb-sub">{{ $record->description ?? ($parent ? 'Part number '.$parent.(isset($pnNames[$parent]) ? ' - '.$pnNames[$parent] : '') : '') }}</p>
            @if ($approval && $record->approval_status === 'returned' && $record->return_reason)
                <p class="wb-sub" style="color:#b91c1c"><strong>Returned for correction:</strong> {{ $record->return_reason }}</p>
            @endif
        </div>
        @if ($approval)
            <div class="toolbar"><span class="badge {{ $statusBadge[$record->approval_status][0] ?? 'badge-gray' }}" style="font-size:.8rem">{{ $statusBadge[$record->approval_status][1] ?? $record->approval_status }}</span></div>
        @endif
    </div>

    @if (isset($items))
        <div class="card">
            <div class="card-header"><h2><i class="{{ $def['icon'] }}"></i>Items ({{ $items->count() }})</h2></div>
            <div class="table-wrap">
                <table class="list">
                    <thead><tr><th class="num">Order</th><th>Part number</th><th>Description</th><th class="num">Qty</th><th>Part type</th><th class="num">Lead days</th><th class="num">Calc. lead days</th></tr></thead>
                    <tbody>
                    @foreach ($items as $item)
                        <tr wire:key="i-{{ $item->id }}">
                            <td class="num">{{ $item->order_by }}</td>
                            <td class="strong">
                                @if (isset($pnIds[$item->child_part_number]))
                                    <a href="{{ route('bom.show', ['master' => 'part-numbers', 'id' => $pnIds[$item->child_part_number]]) }}">{{ $item->child_part_number }}</a>
                                @else
                                    {{ $item->child_part_number }}
                                @endif
                            </td>
                            <td>{{ $pnNames[$item->child_part_number] ?? '' }}</td>
                            <td class="num">{{ $item->qty !== null ? rtrim(rtrim((string) $item->qty, '0'), '.') : '' }}</td>
                            <td>{{ $item->part_type }}</td>
                            <td class="num">{{ $item->lead_days }}</td>
                            <td class="num">{{ $item->calc_lead_days }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="card">
            <div class="card-header"><h2><i class="{{ $def['icon'] }}"></i>Details</h2></div>
            <div class="card-body">
                <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:10px 18px">
                    @foreach ($fields as $column => $label)
                        @if (! in_array($column, $skip, true) && property_exists($record, $column))
                            <div><div class="muted" style="font-size:.75rem">{{ $label }}</div>
                                <div>{{ $value($record->{$column}) }} @if (isset($names[$column]))<span class="muted">({{ $names[$column] }})</span>@endif</div></div>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>

        @if (isset($links))
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-link"></i>Made of</h2></div>
                <div class="card-body">
                    @foreach ($links as $label => [$code, $id, $target, $desc])
                        <p><span class="muted">{{ $label }}:</span>
                            @if ($id) <a class="strong" href="{{ route('bom.show', ['master' => $target, 'id' => $id]) }}">{{ $code }}</a> @else <span class="strong">{{ $code ?? '—' }}</span> @endif
                            {{ $desc }} @if ($code && ! $id)<span class="badge badge-yellow">not in the {{ strtolower($label) }} master yet</span>@endif</p>
                    @endforeach
                </div>
            </div>
            @foreach ($structure as $key => $s)
                @if ($s['children']->isNotEmpty() || $s['usedIn']->isNotEmpty())
                    @php
                        $no = $key === 'trees' ? 'tree_no' : 'cluster_no';
                    @endphp
                    <div class="card">
                        <div class="card-header"><h2><i class="fa-solid {{ $key === 'trees' ? 'fa-sitemap' : 'fa-cubes' }}"></i>{{ $key === 'trees' ? 'Tree' : 'Cluster' }}</h2></div>
                        <div class="table-wrap">
                            <table class="list">
                                <thead><tr><th>{{ $key === 'trees' ? 'Tree' : 'Cluster' }} no</th><th></th><th>Part number</th><th>Description</th><th class="num">Qty</th></tr></thead>
                                <tbody>
                                @foreach ($s['children'] as $r)
                                    <tr><td>{{ $r->{$no} }}</td><td><span class="badge badge-blue">contains</span></td><td class="strong">{{ $r->child_part_number }}</td><td>{{ $pnNames[$r->child_part_number] ?? '' }}</td><td class="num">{{ $r->qty !== null ? rtrim(rtrim((string) $r->qty, '0'), '.') : '' }}</td></tr>
                                @endforeach
                                @foreach ($s['usedIn'] as $r)
                                    <tr><td>{{ $r->{$no} }}</td><td><span class="badge badge-gray">used in</span></td><td class="strong">{{ $r->parent_part_number }}</td><td>{{ $pnNames[$r->parent_part_number] ?? '' }}</td><td class="num">{{ $r->qty !== null ? rtrim(rtrim((string) $r->qty, '0'), '.') : '' }}</td></tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            @endforeach
        @endif

        @if (isset($partNumbers))
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-barcode"></i>Part numbers using it ({{ number_format($partNumbers['count']) }})</h2></div>
                <div class="table-wrap">
                    <table class="list">
                        <thead><tr><th>Part number</th><th>Description</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse ($partNumbers['rows'] as $p)
                            <tr><td class="strong"><a href="{{ route('bom.show', ['master' => 'part-numbers', 'id' => $p->id]) }}">{{ $p->part_number }}</a></td><td>{{ $p->description }}</td>
                                <td><span class="badge {{ $statusBadge[$p->approval_status][0] ?? 'badge-gray' }}">{{ $statusBadge[$p->approval_status][1] ?? $p->approval_status }}</span></td></tr>
                        @empty
                            <tr><td colspan="3" class="muted">None.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif

    @if ($extra !== [])
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-box-archive"></i>Other old columns</h2></div>
            <div class="card-body">
                @foreach ($extra as $table => $columns)
                    <p class="muted" style="margin-bottom:6px">{{ $table }}</p>
                    <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px 18px;margin-bottom:12px">
                        @foreach ($columns as $column => $v)
                            <div><div class="muted" style="font-size:.75rem">{{ $column }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div></div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($approval && $record->approval_status === 'awaiting')
        @can('bom.masters.approve')
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-stamp"></i>Approval</h2></div>
                <div class="card-body">
                    <div class="form-group"><label>Reason (to return for correction)</label><textarea class="form-control" rows="2" wire:model="reason"></textarea></div>
                    <div class="toolbar" style="justify-content:flex-end">
                        <button type="button" class="btn btn-outline" wire:click="returnForCorrection"><i class="fa-solid fa-rotate-left"></i> Return for correction</button>
                        <button type="button" class="btn btn-accent" wire:click="approve" wire:confirm="Approve {{ $record->{$keyColumn} }}?"><i class="fa-solid fa-check"></i> Approve</button>
                    </div>
                </div>
            </div>
        @endcan
    @endif
</div>

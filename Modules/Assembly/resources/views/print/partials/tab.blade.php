{{-- One running card tab: $t (definition), $v (values), $names (empcode => name) --}}
@php $d = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->format('d-M-Y') : ''; @endphp
<section>
    <h2>{{ $t['title'] }}</h2>
    @if (! empty($t['f']))
        <div class="kv">@foreach ($t['f'] as $k => $label)@php
            $val = (string) ($v['f'][$k] ?? '');
            $val = isset($t['choices'][$k]) ? ($t['choices'][$k][$val] ?? 'Not set') : (in_array($k, $t['emp'] ?? [], true) && $val !== '' ? ($names[$val] ?? $val) : $val);
        @endphp<span>{{ $label }}: <strong>{{ $val }}</strong></span>@endforeach</div>
    @endif
    @foreach ($t['g'] ?? [] as $g => $grid)
        @php $cols = \Modules\Assembly\Services\FloorService::cols($grid); @endphp
        @if (count($t['g']) > 1 || $grid['title'] !== $t['title'])<h3>{{ $grid['title'] }}</h3>@endif
        <table>
            <thead><tr><th></th>@foreach ($cols as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
            <tbody>@foreach (\Modules\Assembly\Services\FloorService::rows($grid, $v) as $r => $rowLabel)<tr><td>{{ $rowLabel }}</td>@foreach (array_keys($cols) as $c)<td>{{ $v['g'][$g][$r][$c] ?? '' }}</td>@endforeach</tr>@endforeach</tbody>
        </table>
    @endforeach
    @if (isset($t['x']) && ! empty($v['x']))
        <h3>{{ $t['x']['title'] }}</h3>
        <table>
            <thead><tr>@foreach ($t['x']['cols'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($v['x'] as $row)<tr>@foreach (array_keys($t['x']['cols']) as $c)<td>{{ $row[$c] ?? '' }}</td>@endforeach</tr>@endforeach</tbody>
        </table>
    @endif
    @if (! empty($t['s']))
        @if (isset($t['s_title']))<h3>{{ $t['s_title'] }}</h3>@endif
        <table>
            <thead><tr><th>{{ isset($t['s_title']) ? 'Test' : 'Step' }}</th><th>{{ isset($t['s_title']) ? 'Witnessed by' : 'Done by' }}</th><th>Date</th></tr></thead>
            <tbody>@foreach ($t['s'] as $k => $label)@php $s = $v['s'][$k] ?? ['by' => '', 'on' => '']; @endphp
                <tr><td>{{ $label }}</td><td>{{ $s['by'] !== '' ? ($names[$s['by']] ?? $s['by']) : '' }}</td><td>{{ $d($s['on']) }}</td></tr>@endforeach</tbody>
        </table>
    @endif
</section>

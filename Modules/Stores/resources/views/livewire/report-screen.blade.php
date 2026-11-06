@php
    $uses = fn (string $filter) => in_array($filter, $def[2], true);
    $fmt = function ($value, string $col) use ($result) {
        if ($value === null || $value === '') {
            return '';
        }
        if (in_array($col, $result['money'], true)) {
            return \Modules\Sales\Support\Money::format((string) $value);
        }

        return is_float($value) ? rtrim(rtrim(number_format($value, 3, '.', ','), '0'), '.') : $value;
    };
    $numeric = fn ($v) => is_int($v) || is_float($v);
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    $chips = array_filter([
        ($f['from'] ?? '') !== '' || ($f['to'] ?? '') !== '' ? 'Date: '.($date($f['from']) ?: 'start').' to '.($date($f['to']) ?: 'today') : null,
        ($f['month'] ?? '') !== '' ? 'Month: '.($months[$f['month']] ?? $f['month']) : null,
        ($f['months'] ?? '') !== '' ? 'No movement for '.$f['months'].' months' : null,
        ($f['supplier_id'] ?? '') !== '' ? 'Supplier: '.($suppliers[$f['supplier_id']] ?? '') : null,
        ($f['group'] ?? '') !== '' ? 'Part group: '.($partGroups[$f['group']] ?? $f['group']) : null,
        ($f['part'] ?? '') !== '' ? 'Part: '.$f['part'] : null,
        ($f['dc_type'] ?? '') !== '' ? 'DC type: '.ucwords(str_replace('_', ' ', $f['dc_type'])) : null,
        ($f['state'] ?? '') !== '' ? ($def[4][$f['state']] ?? $f['state']) : null,
        ($f['positive'] ?? '') === '1' ? 'Stock above zero' : null,
        ($f['wo'] ?? '') !== '' ? 'Work order: '.$f['wo'] : null,
        ($f['serial'] ?? '') !== '' ? 'Serial: '.$f['serial'] : null,
    ]);
@endphp
<div x-data="{ open: false }" @keydown.escape.window="open = false">
    <div class="card">
        <div class="card-header">
            <div>
                <h2><i class="fa-solid fa-chart-column"></i>{{ $def[0] }} <span class="muted" style="margin-left:6px;font-weight:500">({{ number_format($result['rows']->count()) }} rows)</span></h2>
                <div class="muted" style="margin-top:2px">{{ $def[3] }}</div>
            </div>
            <div class="toolbar">
                <span wire:loading class="muted"><i class="fa-solid fa-spinner fa-spin"></i> Loading…</span>
                <button type="button" class="btn btn-primary" @click="open = true"><i class="fa-solid fa-sliders"></i> Report &amp; Filters</button>
                <button type="button" class="btn btn-outline" wire:click="export" title="Download this report as Excel"><i class="fa-solid fa-file-excel" style="color:#1b7f3b"></i> Excel</button>
            </div>
        </div>
        @if ($chips !== [])
            <div class="filter-chips">
                <span class="muted">Filters:</span>
                @foreach ($chips as $chip)<span class="chip">{{ $chip }}</span>@endforeach
                <button type="button" class="btn-link" wire:click="clear" style="font-size:13px">Clear all</button>
            </div>
        @endif
        <div class="table-wrap">
            <table class="list">
                <thead><tr>@foreach ($result['columns'] as $col => $label)<th @class(['num' => $numeric($shown->first()[$col] ?? null)])>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                @forelse ($shown as $i => $row)
                    <tr wire:key="rr-{{ $report }}-{{ $i }}">@foreach (array_keys($result['columns']) as $col)
                        <td @class(['num' => $numeric($row[$col] ?? null), 'strong' => $loop->first])>{{ $fmt($row[$col] ?? null, $col) }}</td>
                    @endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($result['columns']) }}"><div class="empty-state"><i class="fa-solid fa-chart-column"></i>No data for these filters. Use <strong>Report &amp; Filters</strong> to change them.</div></td></tr>
                @endforelse
                </tbody>
                @if ($result['totals'] !== [] && $result['rows']->isNotEmpty())
                    <tfoot><tr>@foreach (array_keys($result['columns']) as $col)
                        <td @class(['num' => isset($result['totals'][$col]), 'strong' => true])>{{ $loop->first ? 'Total' : (isset($result['totals'][$col]) ? $fmt((float) $result['totals'][$col], $col) : '') }}</td>
                    @endforeach</tr></tfoot>
                @endif
            </table>
        </div>
        @if ($result['rows']->count() > $limit)
            <div class="card-footer muted">Showing the first {{ number_format($limit) }} rows. Excel gives all {{ number_format($result['rows']->count()) }}.</div>
        @endif
    </div>

    {{-- Report & filters pop-up --}}
    <div class="modal-backdrop" x-show="open" x-cloak x-transition.opacity @click.self="open = false">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="rep-modal-title">
            <div class="modal-header">
                <h2 id="rep-modal-title"><i class="fa-solid fa-sliders"></i> Report &amp; Filters</h2>
                <button type="button" class="modal-close" @click="open = false" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="modal-body">
                <div class="form-group"><label>Report</label>
                    <select class="form-control" wire:model.live="report">
                        @foreach ($groups as $group => $items)
                            <optgroup label="{{ $group }}">@foreach ($items as $key => $r)<option value="{{ $key }}">{{ $r[0] }}</option>@endforeach</optgroup>
                        @endforeach
                    </select>
                    <span class="muted" style="display:block;margin-top:5px">{{ $def[3] }}</span>
                </div>
                <div class="fgrid">
                    @if ($uses('from'))<div class="form-group"><label>From date</label><input type="date" class="form-control" wire:model="f.from"></div>@endif
                    @if ($uses('to'))<div class="form-group"><label>{{ $uses('from') ? 'To date' : 'As on date' }}</label><input type="date" class="form-control" wire:model="f.to"></div>@endif
                    @if ($uses('months'))<div class="form-group"><label>Months without movement</label><input type="number" min="1" class="form-control" wire:model="f.months" placeholder="18"></div>@endif
                    @if ($uses('month'))
                        <div class="form-group"><label>Month</label>
                            <select class="form-control" wire:model="f.month"><option value="">{{ $monthBlank }}</option>@foreach ($months as $m => $label)<option value="{{ $m }}">{{ $label }}</option>@endforeach</select></div>
                    @endif
                    @if ($uses('supplier'))
                        <div class="form-group" style="grid-column:span 2"><label>Supplier name</label>
                            <select class="form-control" wire:model="f.supplier_id"><option value="">All suppliers</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
                    @endif
                    @if ($uses('group'))
                        <div class="form-group"><label>Part group</label>
                            <select class="form-control" wire:model="f.group"><option value="">All</option>@foreach ($partGroups as $c => $n)<option value="{{ $c }}">{{ $c }} - {{ $n }}</option>@endforeach</select></div>
                    @endif
                    @if ($uses('wo'))<div class="form-group"><label>Work order</label><input type="text" class="form-control" wire:model="f.wo" placeholder="Part of the number"></div>@endif
                    @if ($uses('serial'))<div class="form-group"><label>Serial number</label><input type="text" class="form-control" wire:model="f.serial" placeholder="Part of the number"></div>@endif
                    @if ($uses('part'))<div class="form-group"><label>Part number</label><input type="text" class="form-control" wire:model="f.part" placeholder="Part of the number"></div>@endif
                    @if ($uses('dc_type'))
                        <div class="form-group"><label>DC type</label>
                            <select class="form-control" wire:model="f.dc_type"><option value="">All</option>@foreach (['returnable' => 'Returnable', 'non_returnable' => 'Non returnable', 'rework' => 'Rework', 'subcontract' => 'Sub-contract', 'manual' => 'Manual'] as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
                    @endif
                    @if ($uses('state'))
                        <div class="form-group"><label>Show</label>
                            <select class="form-control" wire:model="f.state"><option value="">All</option>@foreach ($def[4] ?? [] as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
                    @endif
                    @if ($uses('positive'))
                        <div class="form-group"><label>Stock</label>
                            <select class="form-control" wire:model="f.positive"><option value="1">Above zero</option><option value="0">All parts</option></select></div>
                    @endif
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" wire:click="clear"><i class="fa-solid fa-eraser"></i> Clear</button>
                <span style="flex:1"></span>
                <button type="button" class="btn btn-outline" wire:click="$refresh" @click="open = false"><i class="fa-solid fa-table"></i> Show report</button>
                <button type="button" class="btn btn-primary" wire:click="export" @click="open = false"><i class="fa-solid fa-file-excel"></i> Download Excel</button>
            </div>
        </div>
    </div>
</div>

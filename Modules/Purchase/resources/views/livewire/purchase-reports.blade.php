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
    // Filters in use, shown as chips above the table
    $chips = array_filter([
        ($f['from'] ?? '') !== '' || ($f['to'] ?? '') !== '' ? 'Date: '.($date($f['from']) ?: 'start').' to '.($date($f['to']) ?: 'today') : null,
        ($f['supplier_id'] ?? '') !== '' ? 'Supplier: '.($suppliers[$f['supplier_id']] ?? '') : null,
        ($f['po_type'] ?? '') !== '' ? 'PO type: '.(config('fcc_purchase.po_types')[$f['po_type']][0] ?? '') : null,
        ($f['group'] ?? '') !== '' ? 'Part group: '.($partGroups[$f['group']] ?? $f['group']) : null,
        ($f['part'] ?? '') !== '' ? 'Part: '.$f['part'] : null,
        ($f['po'] ?? '') !== '' ? 'PO: '.$f['po'] : null,
        ($f['originator'] ?? '') !== '' ? 'Originator: '.$f['originator'] : null,
        ($f['flag'] ?? '') !== '' ? str_replace('_', ' ', ucfirst($f['flag'])) : null,
        ($f['critical'] ?? '') !== '' ? ($f['critical'] === '1' ? 'Critical' : 'Not critical') : null,
        ($f['method'] ?? '') !== '' ? 'Method: '.($methods[$f['method']] ?? '') : null,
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
                    @if ($uses('dates'))
                        <div class="form-group"><label>From date</label><input type="date" class="form-control" wire:model="f.from"></div>
                        <div class="form-group"><label>To date</label><input type="date" class="form-control" wire:model="f.to"></div>
                    @endif
                    @if ($uses('supplier'))
                        <div class="form-group" style="grid-column:span 2"><label>Supplier name</label>
                            <select class="form-control" wire:model="f.supplier_id"><option value="">All suppliers</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
                    @endif
                    @if ($uses('type'))
                        <div class="form-group"><label>PO type</label>
                            <select class="form-control" wire:model="f.po_type"><option value="">All</option>@foreach (config('fcc_purchase.po_types') as $c => $t)<option value="{{ $c }}">{{ $t[0] }}</option>@endforeach</select></div>
                    @endif
                    @if ($uses('group'))
                        <div class="form-group"><label>Part group</label>
                            <select class="form-control" wire:model="f.group"><option value="">All</option>@foreach ($partGroups as $c => $n)<option value="{{ $c }}">{{ $c }} - {{ $n }}</option>@endforeach</select></div>
                    @endif
                    @if ($uses('part'))<div class="form-group"><label>Part number</label><input type="text" class="form-control" wire:model="f.part" placeholder="Part of the number"></div>@endif
                    @if ($uses('po'))<div class="form-group"><label>PO number</label><input type="text" class="form-control" wire:model="f.po" placeholder="Part of the number"></div>@endif
                    @if ($uses('originator'))
                        <div class="form-group"><label>PO originator</label>
                            <select class="form-control" wire:model="f.originator"><option value="">All</option>@foreach ($originators as $o)<option>{{ $o }}</option>@endforeach</select></div>
                    @endif
                    @if ($uses('flags'))
                        <div class="form-group"><label>First article | development</label>
                            <select class="form-control" wire:model="f.flag"><option value="">All</option><option value="sample_order">First article (sample)</option>
                                <option value="development">Development</option><option value="new_product_development">New product development</option><option value="premium_po">Premium price</option></select></div>
                    @endif
                    @if ($uses('critical'))
                        <div class="form-group"><label>Criticality</label><select class="form-control" wire:model="f.critical"><option value="">All</option><option value="1">Critical</option><option value="0">Not critical</option></select></div>
                    @endif
                    @if ($uses('method'))
                        <div class="form-group"><label>Assessment method</label><select class="form-control" wire:model="f.method"><option value="">All</option>@foreach ($methods as $c => $m)<option value="{{ $c }}">{{ $m }}</option>@endforeach</select></div>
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

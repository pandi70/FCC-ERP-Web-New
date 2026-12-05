@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-M-Y') : '';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $b->bom_no }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #111; line-height: 1.35; }
        h1 { text-align: center; font-size: 17px; margin: 10px 0; }
        .ref { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #d9d9d9; font-weight: 400; text-align: left; }
        th, td { border: 1px solid #c8c8c8; padding: 3px 5px; vertical-align: top; }
        .r { text-align: right; }
        .sub td { color: #444; }
        .sub td:first-child { padding-left: 18px; }
        .sign { display: flex; justify-content: space-between; margin-top: 40px; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
<div class="bar" style="text-align:right;margin-bottom:10px"><button type="button" onclick="window.print()">Print</button></div>
<p>{{ $company['name'] }}</p>
<h1>Bill of Materials</h1>
<div class="ref">
    <span>BOM {{ $b->bom_no }} dt: {{ $date($b->bom_date) }}@if ($b->old_bom_no) &middot; amends {{ $b->old_bom_no }} (Type {{ $b->amend_type ?: 'A' }})@endif</span>
    <span>WO {{ $b->wo_no }} &middot; Serial {{ $b->serial_no }}@if ($b->tag_no) &middot; Tag {{ $b->tag_no }}@endif</span>
</div>
<div class="ref">
    <span>Qty {{ $qty($serial->qty ?? 1) }}@if ($serial?->assembly_date) &middot; MS-4B {{ $date($serial->assembly_date) }}@endif @if ($serial?->delivery_date) &middot; MS-6B {{ $date($serial->delivery_date) }}@endif</span>
    <span>@if ($b->spare)Spare BOM &middot; @endif @if ($b->held_at)ON HOLD &middot; @endif Stage: {{ ucfirst($b->stage) }}</span>
</div>
<table>
    <thead><tr><th>S.no</th><th>Sec.</th><th>Part number</th><th>Description</th><th>Unit</th><th class="r">Qty</th><th>Type</th><th>Tree / cluster</th></tr></thead>
    <tbody>
    @foreach ($lines as $l)
        <tr><td>{{ $l->sno }}</td><td>{{ $l->section }}</td><td>{{ $l->part_number }}</td><td>{{ str_replace(["\r", "\n"], ' ', (string) $l->description) }}</td><td>{{ $l->uom }}</td><td class="r">{{ $qty($l->qty) }}</td><td>{{ $l->part_type }}</td><td>{{ $l->part_name }}</td></tr>
        @if ($l->part_type === 'X')
            @foreach ($clusters[$l->part_name] ?? [] as $c)
                <tr class="sub"><td></td><td></td><td>{{ $c->part_number }}</td><td>{{ str_replace(["\r", "\n"], ' ', (string) $c->description) }}</td><td>{{ $c->uom }}</td><td class="r">{{ $qty((float) $c->qty * (float) $l->qty) }}</td><td>{{ $c->part_type }}</td><td>{{ $c->tree_no }}</td></tr>
            @endforeach
        @endif
    @endforeach
    </tbody>
</table>
@if ($b->remarks)<p style="margin-top:10px">Remarks: {{ $b->remarks }}</p>@endif
<div class="sign"><span>Prepared by: {{ $b->created_by_code }}</span><span>Checked and released by: {{ $b->released_by_code }} {{ $date($b->released_at) }}</span><span>Planning: {{ $b->planned_by }} {{ $date($b->planned_at) }}</span></div>
</body>
</html>

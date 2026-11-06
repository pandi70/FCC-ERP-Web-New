<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $order->iss_no }}</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111; line-height: 1.35; }
        .head { display: flex; justify-content: space-between; }
        .head img { height: 58px; }
        h1 { text-align: center; font-size: 19px; margin: 18px 0 12px; }
        .ref { display: grid; grid-template-columns: 1fr 1fr; gap: 3px 24px; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #d9d9d9; font-weight: 400; text-align: left; }
        th, td { border: 1px solid #c8c8c8; padding: 4px 6px; vertical-align: top; }
        .r { text-align: right; }
        .sign { display: flex; justify-content: space-between; margin-top: 60px; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
<div class="bar" style="text-align:right;margin-bottom:10px"><button type="button" onclick="window.print()">Print</button></div>
<div class="head"><p>{{ $company['name'] }}<br>@foreach ($company['address'] as $line){{ $line }}<br>@endforeach</p><img src="{{ asset('images/fcc-logo.png') }}" alt="FCC"></div>
<h1>Assembly Order</h1>
<div class="ref">
    <span>Assembly order: {{ $order->iss_no }}</span><span>Date: {{ $order->iss_date ? \Illuminate\Support\Carbon::parse($order->iss_date)->format('d-M-Y') : '' }}</span>
    <span>WO no: {{ $order->order_no }}</span><span>Due date: {{ $order->due_date ? \Illuminate\Support\Carbon::parse($order->due_date)->format('d-M-Y') : '' }}</span>
    <span>Serial no: {{ $order->serial_no }}</span><span>BOM: {{ $order->bom_no }}</span>
    <span>Tag no: {{ $tag }}</span><span>Quantity: {{ (float) $order->ord_qty }}</span>
    <span>Raised by: {{ $order->ordered_by_code }}</span><span>@if ($order->kit_on)Kit requested: {{ \Illuminate\Support\Carbon::parse($order->kit_on)->format('d-M-Y') }} {{ $order->kit_by_code }}@endif</span>
</div>
@if ((int) $order->completed === 5)<p style="margin-bottom:10px"><strong>Reversed {{ $order->reversed_on ? \Illuminate\Support\Carbon::parse($order->reversed_on)->format('d-M-Y') : '' }}</strong></p>@endif
<table>
    <thead><tr><th>S.no</th><th>Part number</th><th>Description</th><th>Unit</th><th class="r">Required</th><th class="r">Issued</th></tr></thead>
    <tbody>@foreach ($lines as $l)<tr><td>{{ $l->sno }}</td><td>{{ $l->part_number }}</td><td>{{ $l->description }}</td><td>{{ $l->uom }}</td><td class="r">{{ (float) $l->qty_required }}</td><td class="r">{{ (float) $l->qty_issued }}</td></tr>@endforeach</tbody>
</table>
@if ($order->remarks)<p style="margin-top:12px">{{ $order->remarks }}</p>@endif
<div class="sign"><span>Planning</span><span>Stores</span><span>Assembly</span></div>
</body>
</html>

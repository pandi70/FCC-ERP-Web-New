<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $order->ao_no }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111; line-height: 1.35; }
        h1 { text-align: center; font-size: 19px; margin: 12px 0; }
        h2 { font-size: 13px; margin: 14px 0 6px; }
        .ref { display: flex; justify-content: space-between; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #d9d9d9; font-weight: 400; text-align: left; }
        th, td { border: 1px solid #c8c8c8; padding: 4px 6px; vertical-align: top; }
        .r { text-align: right; }
        .sign { display: flex; justify-content: space-between; margin-top: 40px; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
<div class="bar" style="text-align:right;margin-bottom:10px"><button type="button" onclick="window.print()">Print</button></div>
<p>{{ $company['name'] }}</p>
<h1>{{ trim((string) $type) }} Order</h1>
<div class="ref"><span>AO No &amp; Date: {{ $order->ao_no }} &amp; {{ \Illuminate\Support\Carbon::parse($order->ao_date)->format('d M Y') }}</span><span>Amendment No &amp; Date: NILL</span><span>Status: {{ trim((string) $status) }}</span></div>
<table style="margin-bottom:10px">
    <tr><th>Work order</th><td>{{ $order->wo_no }}</td><th>Serial number</th><td>{{ $order->serial_no }}</td><th>Total lead days</th><td>{{ (float) $order->total_lead_days }}</td></tr>
    <tr><th>Description</th><td colspan="3">{{ $description }}</td><th>Previous / next process</th><td>{{ $flow[0] }} / {{ $flow[1] }}</td></tr>
    @if ($colour)<tr><th>Actuator colour</th><td colspan="5">{{ $colour }}</td></tr>@endif
</table>
<table>
    <thead><tr><th>Seq</th><th>Task code</th><th>Task description</th><th>Variant</th><th>Reference document</th><th class="r">Std time</th><th class="r">Lead days</th><th>Witness</th><th>Done by / date</th></tr></thead>
    <tbody>
    @foreach ($lines as $l)
        <tr><td>{{ $l->seq }}</td><td>{{ $l->activity_code }}</td><td>{{ $l->description }}</td><td>{{ $l->variant }}</td><td>{{ $l->ref_docs }}</td><td class="r">{{ $l->std_time }}</td><td class="r">{{ (float) $l->lead_days }}</td><td>{{ $l->witness }}</td><td></td></tr>
    @endforeach
    </tbody>
</table>
@if ($coats->isNotEmpty())
    <h2>Coating system {{ $order->coating_code }} ({{ $coats->max('coat_seq') }} coats)</h2>
    <table>
        <thead><tr><th>Coat</th><th>Paint part</th><th>Product</th><th class="r">DFT</th><th class="r">WFT</th><th>Colour</th><th>Curing</th><th>Thinner</th><th>Pot life</th><th>Mixing ratio</th></tr></thead>
        <tbody>@foreach ($coats as $c)
            <tr><td>{{ $c->coat_seq }}</td><td>{{ $c->paint_part }}</td><td>{{ $c->product }}</td><td class="r">{{ $c->dft }}</td><td class="r">{{ $c->wft }}</td><td>{{ $c->colour ?? '-' }}</td><td>{{ (float) $c->curing_period ?: '' }}</td><td>{{ $c->thinner_part }}</td><td>{{ $c->pot_life }}</td><td>{{ $c->mixing_ratio }}</td></tr>
        @endforeach</tbody>
    </table>
@endif
@if ($equipment->isNotEmpty())
    <h2>Test equipment</h2>
    <table>
        <thead><tr><th>Part number</th><th>Description</th></tr></thead>
        <tbody>@foreach ($equipment as $e)<tr><td>{{ $e->part_number }}</td><td>{{ $e->description }}</td></tr>@endforeach</tbody>
    </table>
@endif
@if ($order->notes)<p style="margin-top:12px">Notes: {{ $order->notes }}</p>@endif
<div class="sign"><span>Raised by: {{ $order->raised_by_code }}</span><span>Received by</span></div>
</body>
</html>

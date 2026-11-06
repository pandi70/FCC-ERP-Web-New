@php
    $value = 0;
    $title = ['returnable' => 'Returnable Delivery Challan', 'non_returnable' => 'Non-returnable Delivery Challan', 'rework' => 'Rework Delivery Challan', 'subcontract' => 'Sub-contract Delivery Challan', 'manual' => 'Delivery Challan'][$dc->dc_type] ?? 'Delivery Challan';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $dc->dc_no }}</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111; line-height: 1.35; }
        .head { display: flex; justify-content: space-between; }
        .head img { height: 58px; }
        h1 { text-align: center; font-size: 19px; margin: 18px 0 12px; }
        .ref { display: flex; justify-content: space-between; margin-bottom: 14px; }
        .to { margin-bottom: 14px; }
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
<div class="head"><p>{{ $company['name'] }}<br>@foreach ($company['address'] as $line){{ $line }}<br>@endforeach Phone # {{ $company['phone'] }}<br>CIN :{{ $company['cin'] }} | GST No :{{ $company['gst'] }}</p><img src="{{ asset('images/fcc-logo.png') }}" alt="FCC"></div>
<h1>{{ $title }}</h1>
<div class="ref"><span>DC # {{ $dc->dc_no }} dt:{{ \Illuminate\Support\Carbon::parse($dc->dc_date)->format('d-M-Y') }}</span><span>@if ($dc->po_no)PO {{ $dc->po_no }}@endif @if ($dc->grn_no) GRN {{ $dc->grn_no }}@endif @if ($dc->line_rejection_no) {{ $dc->line_rejection_no }}@endif @if ($dc->debit_note_no) Debit note {{ $dc->debit_note_no }}@endif</span></div>
<p class="to">To: {{ $dc->supplier_name }}@if ($supplier)<br>{{ $supplier->address }}<br>{{ $supplier->city }} {{ $supplier->pincode }}@if ($supplier->gst_no)<br>GST: {{ $supplier->gst_no }}@endif @endif</p>
<table>
    <thead><tr><th>S.no</th><th>Part number / description</th><th>Batch</th><th class="r">Qty</th><th class="r">Unit value</th><th class="r">Value</th></tr></thead>
    <tbody>
    @foreach ($lines as $l)
        @php($value += (float) $l->qty * (float) $l->unit_value)
        <tr><td>{{ $l->sno }}</td><td>{{ $l->part_number }}@if ($l->description)<br>{{ $l->description }}@endif</td><td>{{ $l->batch_no }}</td><td class="r">{{ number_format((float) $l->qty, 2, '.', '') }}</td><td class="r">{{ number_format((float) $l->unit_value, 2, '.', '') }}</td><td class="r">{{ number_format((float) $l->qty * (float) $l->unit_value, 2, '.', '') }}</td></tr>
    @endforeach
    <tr><td colspan="5" class="r"><strong>Total value</strong></td><td class="r"><strong>{{ number_format($value, 2, '.', '') }}</strong></td></tr>
    </tbody>
</table>
@if ((float) $dc->cgst + (float) $dc->sgst + (float) $dc->igst > 0)<p style="margin-top:12px">CGST {{ (float) $dc->cgst }}% &middot; SGST {{ (float) $dc->sgst }}% &middot; IGST {{ (float) $dc->igst }}%</p>@endif
<p style="margin-top:12px">@if ($transporter)Transporter: {{ $transporter }}@endif @if ($dc->lr_no) &middot; LR: {{ $dc->lr_no }}@endif @if ($dc->eway_bill_no) &middot; E-way bill: {{ $dc->eway_bill_no }}@endif</p>
@if ($dc->remarks)<p>{{ $dc->remarks }}</p>@endif
<div class="sign"><span>Received by</span><span>For {{ $company['name'] }}</span></div>
</body>
</html>

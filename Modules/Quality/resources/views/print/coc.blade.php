<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>COC/{{ $coc->coc_no }}</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111; line-height: 1.35; }
        h1 { text-align: center; font-size: 19px; margin: 18px 0 4px; }
        .sub { text-align: center; margin-bottom: 14px; }
        .ref { display: flex; justify-content: space-between; margin-bottom: 12px; }
        .to { margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #d9d9d9; font-weight: 400; text-align: left; }
        th, td { border: 1px solid #c8c8c8; padding: 4px 6px; vertical-align: top; }
        .r { text-align: right; }
        .sign { display: flex; justify-content: flex-end; margin-top: 60px; text-align: right; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
<div class="bar" style="text-align:right;margin-bottom:10px"><button type="button" onclick="window.print()">Print</button></div>
<p>{{ $company['name'] }}<br>@foreach ($company['address'] as $line){{ $line }}<br>@endforeach</p>
<h1>Certificate of Conformity</h1>
<p class="sub">{{ $type }}</p>
<div class="ref"><span>COC/{{ $coc->coc_no }}</span><span>Date: {{ \Illuminate\Support\Carbon::parse($coc->coc_date)->format('d M Y') }}</span></div>
<p class="to">Customer: {{ $coc->customer }}<br>Project: {{ $coc->project }}<br>Customer PO: {{ $coc->customer_po }}<br>Our order reference: {{ $coc->wo_no }}</p>
<table>
    <thead><tr><th>S.no</th><th>Serial number</th><th>Part number</th><th>Description</th><th>Heat number</th><th class="r">Qty</th></tr></thead>
    <tbody>
    @foreach ($lines as $l)
        <tr><td>{{ $l->sno }}</td><td>{{ $l->serial_no }}</td><td>{{ $l->part_number }}</td><td>{{ $l->description }}</td><td>{{ $l->heat_no }}</td><td class="r">{{ (float) $l->qty }}</td></tr>
    @endforeach
    </tbody>
</table>
<p style="margin-top:14px">We certify that the items listed above conform to the requirements of the order.</p>
<div class="sign"><span>For {{ $company['name'] }}<br><br><br>{{ $by }}</span></div>
</body>
</html>

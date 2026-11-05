<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Request for Quotation {{ $rfq->number }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 11.5px; color: #111; background: #f3f4f6; }
        .sheet { background: #fff; max-width: 210mm; margin: 16px auto; padding: 14mm 12mm; }
        .head { display: flex; justify-content: space-between; border-bottom: 2px solid #1a3a5c; padding-bottom: 8px; margin-bottom: 10px; }
        .head img { height: 40px; }
        h1 { font-size: 18px; color: #1a3a5c; text-align: right; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; }
        th { background: #eef2f7; }
        .num { text-align: right; }
        .bar { max-width: 210mm; margin: 12px auto 0; text-align: right; }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; } .bar { display: none; } }
    </style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print / Save as PDF</button></div>
<div class="sheet">
    <div class="head">
        <div><img src="{{ asset('images/fcc-logo.png') }}" alt="FCC"><p style="margin-top:6px">{{ config('fcc_purchase.ship_to.company') }}<br>{{ config('fcc_purchase.ship_to.address1') }} {{ config('fcc_purchase.ship_to.address2') }}</p></div>
        <div><h1>REQUEST FOR QUOTATION</h1><p style="text-align:right;margin-top:6px"><strong>RFQ No:</strong> {{ $rfq->number }}<br><strong>Date:</strong> {{ \Illuminate\Support\Carbon::parse($rfq->rfq_date)->format('d-m-Y') }}</p></div>
    </div>
    <p><strong>To:</strong> {{ $supplier->name }} ({{ $supplier->code }})<br>{{ $supplier->address }}, {{ $supplier->city }} {{ $supplier->pincode }}</p>
    <p style="margin-top:8px">Kindly send your best quotation for the items below.</p>
    <table>
        <thead><tr><th>#</th><th>Part number</th><th>Description</th><th class="num">Quantity</th><th>Required by</th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            <tr><td>{{ $l->line_no }}</td><td>{{ $l->part_number }}</td><td>{{ $l->description }}</td><td class="num">{{ rtrim(rtrim((string) $l->qty, '0'), '.') }}</td>
                <td>{{ $l->required_date ? \Illuminate\Support\Carbon::parse($l->required_date)->format('d-m-Y') : '' }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <table>
        @foreach (\Modules\Purchase\Livewire\Rfqs::TERMS + ['special_instruction' => 'Special instruction', 'ld_clause' => 'LD clause', 'notes' => 'Notes'] as $k => $label)
            @if ($rfq->{$k})<tr><td style="width:30%;color:#475569">{{ $label }}</td><td>{{ $rfq->{$k} }}</td></tr>@endif
        @endforeach
    </table>
    <p style="margin-top:24px">For {{ config('fcc_purchase.ship_to.company') }}<br><br>{{ $rfq->raised_by }}</p>
</div>
</body>
</html>

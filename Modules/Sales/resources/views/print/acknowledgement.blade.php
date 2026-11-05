@php($money = fn ($v) => \Modules\Sales\Support\Money::format($v))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Order Acknowledgement {{ $wo->wo_no }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 12px/1.45 'Segoe UI', Arial, sans-serif; color: #1e2d3d; margin: 0; background: #f0f4f8; }
        .sheet { width: 210mm; min-height: 297mm; margin: 16px auto; background: #fff; padding: 16mm 14mm; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #1a3a5c; padding-bottom: 10px; }
        .head img { height: 46px; }
        .head h1 { font-size: 20px; margin: 0; color: #1a3a5c; text-align: right; }
        .head .no { text-align: right; font-size: 13px; margin-top: 4px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 24px; margin: 14px 0; }
        .box { border: 1px solid #d5dde7; border-radius: 4px; padding: 8px 10px; }
        .box h3 { margin: 0 0 4px; font-size: 10px; text-transform: uppercase; letter-spacing: .6px; color: #64748b; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { background: #1a3a5c; color: #fff; text-align: left; padding: 6px; font-size: 10.5px; }
        td { border-bottom: 1px solid #e2e8f0; padding: 6px; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .nowrap { white-space: nowrap; }
        tfoot td { font-weight: 700; border-top: 2px solid #1a3a5c; }
        .terms td:first-child { width: 32%; color: #64748b; }
        .sign { display: flex; justify-content: space-between; margin-top: 46px; }
        .sign div { width: 40%; border-top: 1px solid #1e2d3d; padding-top: 4px; text-align: center; }
        .toolbar { text-align: center; margin: 12px; }
        .toolbar button { padding: 8px 18px; background: #1a3a5c; color: #fff; border: 0; border-radius: 6px; cursor: pointer; font-size: 13px; }
        @media print { body { background: #fff; } .sheet { margin: 0; box-shadow: none; width: auto; min-height: auto; padding: 0; } .toolbar { display: none; } @page { size: A4; margin: 14mm; } }
    </style>
</head>
<body>
<div class="toolbar"><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="sheet">
    <div class="head">
        <div>
            <img src="{{ asset('images/fcc-logo.png') }}" alt="FCC">
            <div style="margin-top:4px;font-weight:600">Flow Control Commune Private Ltd.</div>
        </div>
        <div>
            <h1>ORDER ACKNOWLEDGEMENT</h1>
            <div class="no">Work order <strong>{{ $wo->wo_no }}</strong></div>
            <div class="no">Issue {{ $wo->issue_no }} &middot; {{ $wo->issue_date->format('d-m-Y') }}</div>
        </div>
    </div>

    <div class="grid">
        <div class="box">
            <h3>Customer</h3>
            <strong>{{ $wo->customer->company_name }}</strong><br>
            {!! nl2br(e(trim(implode("\n", array_filter([$wo->customer->address1, $wo->customer->address2, trim($wo->customer->city.' '.$wo->customer->pincode), $wo->customer->country]))))) !!}
            @if ($wo->kind_attention)<br><br>Kind attention: <strong>{{ $wo->kind_attention }}</strong>@endif
        </div>
        <div class="box">
            <h3>Your order</h3>
            LOI: <strong>{{ $wo->loi_no }}</strong>@if ($wo->loi_date) dated {{ $wo->loi_date->format('d-m-Y') }}@endif<br>
            PO: <strong>{{ $wo->customer_po_no }}</strong> dated {{ $wo->customer_po_date->format('d-m-Y') }}<br>
            PO received: {{ $wo->po_receipt_date->format('d-m-Y') }}<br>
            @if ($wo->project) Project: {{ $wo->project }}<br> @endif
            @if ($wo->endUser) End user: {{ $wo->endUser->company_name }} @endif
        </div>
    </div>

    <p>We thank you for your order and confirm its acceptance as follows:</p>

    <table class="terms">
        <tr><td>Item</td><td>{{ $itemDesc ?? '—' }}</td></tr>
        <tr><td>Valve quantity</td><td>{{ $wo->valve_qty }}</td></tr>
        <tr><td>Spare quantity</td><td>{{ $wo->spare_qty }}</td></tr>
        <tr><td>Order value</td><td><strong>{{ $currency }} {{ $money($wo->total_value) }}</strong></td></tr>
        @if ($wo->customer_delivery_date)<tr><td>Delivery requested</td><td>{{ $wo->customer_delivery_date->format('d-m-Y') }}</td></tr>@endif
        @if ($appEngineer)<tr><td>Application engineer</td><td>{{ $appEngineer }}</td></tr>@endif
    </table>

    @if ($wo->lines->isNotEmpty())
        <table>
            <thead>
            <tr><th>Serial no</th><th>Tag no</th><th>Description</th><th class="num">Qty</th><th class="num">Unit price ({{ $currency }})</th><th class="num">Value ({{ $currency }})</th><th>Delivery</th></tr>
            </thead>
            <tbody>
            @foreach ($wo->lines as $line)
                <tr>
                    <td class="nowrap">{{ $line->serial_no }}</td>
                    <td class="nowrap">{{ $line->tag_no ?? $line->part_no }}</td>
                    <td>{{ $line->description }}@if ($line->valve_size || $line->rating)<br><small>{{ trim($line->valve_size.' '.$line->rating.' '.$line->model) }}</small>@endif</td>
                    <td class="num">{{ $line->quantity }} {{ $line->uom }}</td>
                    <td class="num">{{ $money($line->unit_price) }}</td>
                    <td class="num">{{ $money($line->lineValue()) }}</td>
                    <td class="nowrap">{{ ($line->ack_delivery_date ?? $line->cdd)?->format('d-m-Y') }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><td colspan="5">Total ({{ $currency }})</td><td class="num">{{ $money($wo->linesValue()) }}</td><td></td></tr></tfoot>
        </table>
    @endif

    @if ($wo->oa_remarks)
        <p style="margin-top:14px"><strong>Remarks:</strong> {!! nl2br(e($wo->oa_remarks)) !!}</p>
    @endif

    <div class="sign">
        <div>Prepared by</div>
        <div>For Flow Control Commune Private Ltd.<br>Authorised signatory</div>
    </div>
</div>
</body>
</html>

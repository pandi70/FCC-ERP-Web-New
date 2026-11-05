@php
    // FCC purchase order format FR/PU/001: page 1 = order and commercial terms, Annexure-1 = item schedule (with the raw material
    // of direct P parts), Annexure-2 = reference documents of each item in force on the PO date.
    $amount = fn ($v) => number_format((float) $v, 2, '.', '');
    $long = fn ($d) => $d?->format('d-M-Y');
    $short = fn ($d) => $d?->format('d-M-y');
    $totalPages = 1 + count($itemPages) + count($docPages);
    // Part number, then its description (the BOM keeps the material grade on the description's second line)
    $partText = fn (string $pn, ?string $fallback = null) => collect([$pn, ...preg_split('/\R/', trim((string) ($parts[$pn]['description'] ?? $fallback)))])
        ->map(fn ($t) => trim($t))->filter()->map(fn ($t) => e($t))->implode('<br>');
    $rateText = fn ($l) => (float) $l->rate_per_kg > 0 ? '@Rs:'.$amount($l->rate_per_kg).'/kg'.((float) $l->weight > 0 ? '<br>for '.$amount($l->weight).'kg' : '') : '';
    $person = fn ($e) => $e ? trim($e->name.($e->designation ? ', '.$e->designation.($e->department ? '-'.$e->department : '') : '')) : null;
    $mark = $po->status === 'cancelled' ? 'CANCELLED' : (in_array($po->approval_status, ['approved', 'sent'], true) ? null : 'NOT APPROVED');
    $s = $po->supplier;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Purchase Order {{ $po->po_no }}</title>
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111; background: #e5e7eb; line-height: 1.3; }
        .page { width: 210mm; height: 297mm; margin: 14px auto; padding: 14mm 15mm 16mm; background: #fff; position: relative; overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,.15); page-break-after: always; break-after: page; }
        .page:last-child { page-break-after: auto; break-after: auto; }
        .letterhead { display: flex; justify-content: space-between; align-items: flex-start; }
        .letterhead p { font-size: 12.5px; line-height: 1.32; }
        .letterhead img { height: 62px; }
        h1 { text-align: center; font-size: 21px; margin: 22px 0 14px; }
        .refline { display: flex; justify-content: space-between; align-items: baseline; font-size: 12.5px; }
        .refline .title { font-weight: 700; text-decoration: underline; }
        .amend { margin-top: 4px; font-size: 12px; }
        .vendor { display: flex; justify-content: space-between; gap: 20px; margin: 52px 0 0 10px; }
        .vendor .addr { max-width: 46%; }
        .kv { border-collapse: collapse; }
        .kv td { padding: 1px 0; vertical-align: top; }
        .kv td.k { white-space: nowrap; padding-right: 18px; }
        .kv td.c { padding-right: 8px; }
        h3 { font-size: 12.5px; margin: 36px 0 10px 10px; }
        .terms { margin-left: 10px; }
        .terms td.k { width: 160px; }
        .terms td.c { width: 18px; }
        .gap td { padding-top: 14px; }
        .text { margin: 40px 0 0 10px; }
        .text p { margin-bottom: 11px; }
        .sign { position: absolute; left: 25mm; right: 18mm; bottom: 30mm; display: flex; justify-content: space-between; gap: 20px; }
        .sign div { width: 48%; }
        .sign a { color: #111; }
        .formno { position: absolute; right: 15mm; bottom: 12mm; font-size: 11.5px; }
        .mark { position: absolute; top: 45%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 64px; font-weight: 800;
            color: rgba(200, 30, 30, .12); white-space: nowrap; pointer-events: none; letter-spacing: 4px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 34px; font-size: 11.5px; }
        table.items th { background: #d9d9d9; font-weight: 400; text-align: left; padding: 4px 6px; vertical-align: top; font-size: 12.5px; }
        table.items td { padding: 5px 6px 18px; vertical-align: top; border-bottom: 1px solid #c8c8c8; }
        table.items th + th, table.items td + td { border-left: 1px solid #c8c8c8; }
        table.items { border: 1px solid #c8c8c8; }
        table.items .r { text-align: right; }
        .rm { margin-top: 6px; }
        .rm-title { font-size: 12.5px; text-decoration: underline; border-bottom: 1px solid #c8c8c8; padding-bottom: 3px; margin-bottom: 6px; }
        .rm-part { padding-left: 4px; margin-bottom: 6px; }
        table.items.docs td { padding-bottom: 8px; }
        .asof { margin-top: 8px; font-size: 11px; color: #555; }
        .total { display: flex; justify-content: flex-end; gap: 28px; margin: 14px 10px 0 0; font-weight: 700; font-size: 13px; }
        .bar { width: 210mm; margin: 14px auto 0; display: flex; justify-content: flex-end; gap: 8px; }
        .bar { align-items: center; }
        .bar .btn-alt { padding: 7px 16px; font-size: 13px; border: 1px solid #0b4f8a; background: #fff; color: #0b4f8a; border-radius: 5px; text-decoration: none; font-family: inherit; }
        .bar .btn-alt:hover { background: #e8f1fa; }
        .bar-error { color: #b91c1c; font-size: 13px; margin-right: auto; }
        .bar button { padding: 7px 16px; font-size: 13px; cursor: pointer; border: 1px solid #0b4f8a; background: #0b4f8a; color: #fff; border-radius: 5px; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .page { margin: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
@unless ($pdf ?? false)
    <div class="bar">
        @if (session('error'))<span class="bar-error">{{ session('error') }}</span>@endif
        <a class="btn-alt" href="{{ route('purchase.orders.pdf', $po) }}" onclick="this.textContent = 'Preparing PDF…'; setTimeout(() => this.textContent = 'Download PDF', 6000)">Download PDF</a>
        <button type="button" onclick="window.print()">Print</button>
    </div>
@endunless

@php
    $letterhead = '<div class="letterhead"><p>'.e($company['name']).'<br>'.collect($company['address'])->map(fn ($l) => e($l))->implode('<br>')
        .'<br>Phone # '.e($company['phone']).'<br>CIN :'.e($company['cin']).' | GST No :'.e($company['gst']).'</p>'
        // The PDF is made from a local file, so the logo goes in as data rather than a link to the server
        .'<img src="'.(($pdf ?? false) ? 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/fcc-logo.png'))) : asset('images/fcc-logo.png')).'" alt="FCC"></div>';
    $poRef = 'PO # '.e($po->po_no).' dt:'.e($long($po->po_date));
@endphp

{{-- Page 1: order, vendor and commercial terms --}}
<section class="page">
    @if ($mark)<div class="mark">{{ $mark }}</div>@endif
    {!! $letterhead !!}
    <h1>Purchase Order</h1>
    <div class="refline"><span>{!! $poRef !!}</span><span>Page 1 of {{ $totalPages }}</span></div>
    @if ($po->amendment_no > 0)
        <p class="amend">Amendment No. {{ str_pad((string) $po->amendment_no, 2, '0', STR_PAD_LEFT) }}{{ $amendReason ? ' - '.$amendReason : '' }}{{ $po->amend_reason ? ' ('.$po->amend_reason.')' : '' }}</p>
    @endif

    <div class="vendor">
        <div class="addr">
            {{ strtoupper($s->name) }}<br>
            {{ $s->address }}<br>
            {{ trim($s->city.($s->pincode ? '-'.$s->pincode : '').($s->state ? ','.$s->state : '').($s->country ? ','.$s->country : '')) }}
        </div>
        <table class="kv">
            <tr><td class="k">Vendor Code</td><td class="c">:</td><td>{{ $s->code }}</td></tr>
            <tr><td class="k">Vendor Email Id</td><td class="c">:</td><td>{{ $vendorEmail }}</td></tr>
            <tr><td class="k">Vendor GST No</td><td class="c">:</td><td>{{ $s->gst_no }}</td></tr>
            <tr><td class="k">Quote Ref &amp; Date</td><td class="c">:</td><td>{{ $po->quote_ref }}{{ $po->quote_date ? '  Dt.'.$short($po->quote_date) : '' }}</td></tr>
        </table>
    </div>

    <h3>Commercial Terms &amp; Conditions</h3>
    <table class="kv terms">
        @foreach ($terms as $label => $value)
            @if ($value !== null)<tr><td class="k">{{ $label }}</td><td class="c">:</td><td>{{ $value }}</td></tr>@endif
        @endforeach
        <tr><td class="k">Invoice to</td><td class="c">:</td><td>{{ $invoiceTo[0] }}<br>{{ $invoiceTo[1] }}</td></tr>
        <tr><td class="k">Ship to</td><td class="c">:</td><td>{{ $shipTo[0] }}<br>{{ $shipTo[1] }}<br>{{ $shipTo[2] }}</td></tr>
        @foreach ($moreTerms as $label => $value)
            <tr @class(['gap' => $loop->first])><td class="k">{{ $label }}</td><td class="c">:</td><td>{{ $value }}</td></tr>
        @endforeach
        @if ($po->notes)<tr><td class="k">Notes</td><td class="c">:</td><td style="white-space:pre-line">{{ $po->notes }}</td></tr>@endif
    </table>

    <div class="text">
        <p>This order is complete, only when it is read along with FCC’s General Terms &amp; Conditions for Purchase.</p>
        <p>Annexure-1: PO items details, Quantity, Price &amp; Delivery.</p>
        <p>Annexure-2:&nbsp; PO documents list consists of the relevant drawings, material &amp; manufacturing specifications, Project specific requirements and supplementary information.</p>
        <p>Kindly submit your order acceptance within {{ config('fcc_purchase.po_acceptance_days') }} days from PO receipt date.<br>
            Non receipt of order acceptance (Or decline of order) will be considered as order being accepted without any deviation.</p>
        <p>PO Authorization.<br>PO is electronically generated, hence not signed.</p>
    </div>

    <div class="sign">
        <div>Prepared by:<br>
            @if ($preparedBy){{ $person($preparedBy) }}@if ($preparedBy->email)<br><a href="mailto:{{ $preparedBy->email }}">{{ $preparedBy->email }}</a>@endif
            @else{{ $po->creator?->name ?? $po->created_by_code }}@endif
        </div>
        <div>Reviewed and Approved by:<br>
            @if ($approvedBy){{ $person($approvedBy) }}@if ($approvedBy->email)<br><a href="mailto:{{ $approvedBy->email }}">{{ $approvedBy->email }}</a>@endif
            @elseif ($po->approver){{ $po->approver->name }}
            @else<em>Awaiting approval</em>@endif
        </div>
    </div>
    <div class="formno">{{ config('fcc_purchase.po_form_no') }}</div>
</section>

{{-- Annexure-1: item schedule --}}
@foreach ($itemPages as $p => $lines)
    <section class="page">
        @if ($mark)<div class="mark">{{ $mark }}</div>@endif
        {!! $letterhead !!}
        <div class="refline" style="margin-top:26px"><span>{!! $poRef !!}</span><span class="title">Annexure -1 : PO Items Schedule</span><span>Page {{ $p + 2 }} of {{ $totalPages }}</span></div>
        <table class="items">
            <thead><tr>
                <th style="width:7%;white-space:nowrap">Item #</th><th style="width:32%">Part Number &amp; Description</th><th style="width:10%">Due Date</th>
                <th style="width:12%">Unit Rate &amp;<br>Item Weight</th><th style="width:7%">UOM</th><th class="r" style="width:11%">Unit Price<br>({{ $currency }})</th>
                <th style="width:8%">Qty.</th><th class="r" style="width:13%">Net Price<br>({{ $currency }})</th>
            </tr></thead>
            <tbody>
            @foreach ($lines as $l)
                <tr>
                    <td>{{ $l->line_no }}</td>
                    <td>
                        {!! $partText($l->part_number, $l->description) !!}
                        @if ($l->rm_part_numbers)
                            <div class="rm">
                                <div class="rm-title">Raw Material Part Number</div>
                                @foreach ($l->rm_part_numbers as $rm)<div class="rm-part">{!! $partText($rm) !!}</div>@endforeach
                            </div>
                        @endif
                    </td>
                    <td>{{ $short($l->due_date) }}</td>
                    <td>{!! $rateText($l) !!}</td>
                    <td>{{ $l->uom ?: ($parts[$l->part_number]['uom'] ?? '') }}</td>
                    <td class="r">{{ $amount($l->unit_value) }}</td>
                    <td>{{ $amount($l->qty) }}</td>
                    <td class="r">{{ $amount($l->total_value) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($loop->last)
            <div class="total"><span>Total Price:</span><span>{{ $amount($po->total_value) }}</span></div>
        @endif
        <div class="formno">{{ config('fcc_purchase.po_form_no') }}</div>
    </section>
@endforeach

{{-- Annexure-2: PO documents schedule --}}
@foreach ($docPages as $p => $rows)
    <section class="page">
        @if ($mark)<div class="mark">{{ $mark }}</div>@endif
        {!! $letterhead !!}
        <div class="refline" style="margin-top:26px"><span>{!! $poRef !!}</span><span class="title">Annexure -2 : PO documents schedule</span><span>Page {{ $p + 2 + count($itemPages) }} of {{ $totalPages }}</span></div>
        <table class="items docs">
            <thead><tr><th style="width:9%;white-space:nowrap">Item No #</th><th style="width:43%">Part Number &amp; Description</th><th>Reference Document, Issue No &amp; Description</th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr><td>{{ $row['item'] }}</td><td>{!! $partText($row['part']) !!}</td><td>{{ $row['document'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
        @if ($loop->first)<p class="asof">Document issues as on {{ $long($docsAsOn) }}{{ $po->amended_on ? ' (amendment date)' : '' }}.</p>@endif
        <div class="formno">{{ config('fcc_purchase.po_form_no') }}</div>
    </section>
@endforeach
</body>
</html>

@php
    $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-M-Y') : '';
    $money = fn ($v) => \Modules\Sales\Support\Money::format($v);
    $crLine = $crRef.', Iss'.$issue.', '.$d($issueDate);
    $oaLine = $wo->wo_no.', Issue'.$wo->issue_no.', '.$d($wo->issue_date);
    $lines = $wo->lines;
    $desc = fn ($l) => $l->description;
    $address = 'Flow Control Commune Private Ltd., Plot No. K22 & K23 Sipcot Industrial Park, Irungattukottai, Chennai - 602117, INDIA';
    $pairs = function (array $rows) { $rows = array_map(fn ($v) => ($v === null || $v === '') ? 'N/A' : $v, $rows); return array_chunk($rows, (int) ceil(count($rows) / 2), true); };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $wo->wo_no }} contract review documents</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 11px/1.45 Arial, Helvetica, sans-serif; color: #111; margin: 0; background: #e5e7eb; }
        .page { width: 210mm; min-height: 297mm; margin: 14px auto; background: #fff; padding: 14mm 14mm 8mm; display: flex; flex-direction: column; box-shadow: 0 2px 10px rgba(0,0,0,.12); page-break-after: always; }
        .page.landscape { width: 297mm; min-height: 210mm; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; }
        .head img { height: 58px; }
        .head h1 { font-size: 20px; margin: 4px 0 4px; text-align: right; }
        .head .ref { text-align: right; font-size: 10.5px; }
        h2 { color: #8b1a1a; font-size: 15px; font-weight: normal; margin: 6px 0 14px; }
        h3 { color: #8b1a1a; font-size: 11px; font-weight: normal; margin: 18px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #c4c4c4; text-align: left; font-weight: normal; padding: 3px 5px; vertical-align: top; }
        td { border-bottom: 1px solid #c8c8c8; padding: 3px 5px; vertical-align: top; }
        td.num, th.num { text-align: right; }
        .muted td { color: #9ca3af; }
        .info td { border: 0; padding: 1px 5px; }
        .info td:first-child { width: 110px; }
        .two { display: grid; grid-template-columns: 1fr 1fr; gap: 0 22px; align-items: start; }
        .na { margin-left: 10px; color: #111; }
        .foot { margin-top: auto; padding-top: 14px; display: flex; flex-wrap: wrap; justify-content: space-between; font-size: 10px; }
        .foot .addr { flex-basis: 100%; border-top: 1px solid #555; padding-top: 3px; margin-bottom: 6px; }
        .bar { position: sticky; top: 0; background: #1a3a5c; color: #fff; padding: 10px; text-align: center; z-index: 5; }
        .bar button { padding: 7px 16px; background: #fff; color: #1a3a5c; border: 0; border-radius: 5px; cursor: pointer; font-weight: 600; }
        @media print {
            body { background: #fff; } .bar { display: none; }
            .page { margin: 0; box-shadow: none; width: auto; min-height: 271mm; padding: 0; }
            .page.landscape { min-height: 184mm; page: landscape; }
            
            @page { size: A4; margin: 13mm; } @page landscape { size: A4 landscape; }
        }
    </style>
</head>
<body>
<div class="bar">{{ count($docs) }} document{{ count($docs) === 1 ? '' : 's' }} for {{ $wo->wo_no }} &nbsp; <button onclick="window.print()">Download / Save as PDF</button></div>

@foreach ($docs as $doc)
    @php($isOa = in_array($doc, ['oa', 'oa_a1'], true))
    <div class="page {{ $doc === 'oa_a1' ? 'landscape' : '' }}">
        <div class="head">
            <img src="{{ asset('images/fcc-logo.png') }}" alt="FCC">
            <div>
                <h1>{{ $isOa ? 'Order Acceptance' : ($doc === 'psl' ? 'Product Specification List' : 'Contract Review') }}</h1>
                <div class="ref">{{ $isOa ? $oaLine : $crLine }}</div>
            </div>
        </div>

        @if ($doc === 'cr')
            <h3>Revision Control</h3>
            <div class="two">
                <table><tr><th>PO / Amendment Number, Date</th><th>Receipt Date</th></tr>
                    <tr><td>{{ $wo->customer_po_no }}, {{ $d($wo->customer_po_date) }}</td><td>{{ $d($wo->po_receipt_date) }}</td></tr></table>
                <table class="info">
                    <tr><td>FCC Quote Ref.</td><td>: {{ $quoteRef }}</td></tr>
                    <tr><td>Customer</td><td>: {{ $wo->customer->company_name }}</td></tr>
                    <tr><td>End User</td><td>: {{ $wo->endUser?->company_name }}</td></tr>
                    <tr><td>Project</td><td>: {{ $wo->project }}</td></tr>
                    <tr><td>Industry Segment</td><td>: {{ $industry }}</td></tr>
                    <tr><td>Region</td><td>: {{ $region }}</td></tr>
                    <tr><td>Contracts Engineer</td><td>: {{ $contractEngineer }}</td></tr>
                </table>
            </div>
            <h3>Revision History</h3>
            <table><tr><th style="width:50px">Issue</th><th style="width:90px">Date</th><th>Description of change</th><th style="width:220px">Document Sl.No, Clause No</th></tr>
                @forelse ($cr->revisions->sortBy('issue_no') as $r)
                    <tr><td>{{ $r->issue_no }}</td><td>{{ $d($r->issue_date) }}</td><td>{{ $r->description }}</td><td>{{ $r->clauses }}</td></tr>
                @empty
                    <tr><td>{{ $issue }}</td><td>{{ $d($cr->cr_date) }}</td><td>New Release</td><td>New Release</td></tr>
                @endforelse
            </table>
            <h3>Most recent issue No. of the listed Documents are cross referenced against corresponding contract review.</h3>
            <table><tr><th>Doc. Sl.No</th><th>Document Description</th><th>Originator</th><th>Document Reference No.</th><th>Issue</th><th>Date</th><th>Relevent CR Issue</th></tr>
                @forelse ($documents as $i => $x)
                    <tr class="{{ $x['current'] ? '' : 'muted' }}"><td>{{ $i + 1 }}</td><td>{{ $x['desc'] }}</td><td>{{ $x['originator'] }}</td><td>{{ $x['ref'] }}</td><td>{{ $x['issue'] }}</td><td>{{ $d($x['date']) }}</td><td>{{ $x['cr_issue'] }}</td></tr>
                @empty
                    <tr><td colspan="7">No documents listed.</td></tr>
                @endforelse
            </table>
            <div class="foot"><span>FR/AE/007 Iss.1</span><span>{{ $wo->wo_no }}</span></div>

        @elseif ($doc === 'cr_a1')
            <h2>Annexure -1: Technical Requirements</h2>
            <p>Customer requirements, including testing requirements are reviewed and incorporated in:<br>The specification sheets<br>Draft ITP, other project specific procedures</p>
            <h3>3a) Applicable Standards</h3>
            <table><tr><th>Valve Style</th><th>Design Standard</th><th>End Connection Standard</th><th>Face to Face Standard</th></tr>
                @forelse ($standards as $s)<tr>@foreach ($s as $v)<td>{{ $v }}</td>@endforeach</tr>@empty<tr><td colspan="4">N/A</td></tr>@endforelse
            </table>
            <h3>3b) Applicable Notes</h3>
            @forelse ($notes as $i => $note)
                <div style="padding:2px 5px">N{{ 101 + $i }}. &nbsp; {{ $note->description }}</div>
            @empty
                <div style="padding:2px 5px">N/A</div>
            @endforelse
            <h3>3c) Deviations, Categories @if ($deviations->isEmpty())<span class="na">- N/A</span>@endif</h3>
            @foreach ($deviations as $x)<div style="padding:2px 5px">{{ $x }}</div>@endforeach
            <h3>3d) Requirements not stated by Customer but considered necessary by FCC @if ($unstated->isEmpty())<span class="na">- N/A</span>@endif</h3>
            @foreach ($unstated as $x)<div style="padding:2px 5px">{{ $x }}</div>@endforeach
            <h3>3e) Customer Supplied Part @if ($cr->csp->isEmpty())<span class="na">- N/A</span>@endif</h3>
            @if ($cr->csp->isNotEmpty())
                <table><tr><th>Serial Number</th><th>Part No</th><th class="num">Qty</th></tr>
                    @foreach ($cr->csp as $c)<tr><td>{{ $lines->firstWhere('id', $c->work_order_line_id)?->serial_no }}</td><td>{{ $c->part_no }}</td><td class="num">{{ (float) $c->quantity }}</td></tr>@endforeach
                </table>
            @endif
            <h3>3f) General Arrangement Layout</h3>
            <table><tr><th>Template</th><th>Standard / Special</th><th>View</th></tr>
                <tr><td>{{ $gad['template'] ?? 'N/A' }}</td><td>{{ $gad['template'] === 'FCC' ? 'Standard' : ($gad['template'] ? 'Special' : '') }}</td><td>{{ $gad['views'] }}</td></tr></table>
            <div class="foot"><span></span><span>{{ $wo->wo_no }}</span></div>

        @elseif ($doc === 'cr_a2')
            <h2>Annexure -2: CDD as per PO, Equivalent Ex-Works CDD</h2>
            <h3 style="margin-top:0">2a) CDD as per PO delivery terms Vs Equivalent CDD as per Ex-Works terms</h3>
            <div style="color:#8b1a1a;margin-bottom:4px">Delivery Terms as per PO : &nbsp; {{ $deliveryTerms }}</div>
            <table><tr><th>Serial Number</th><th>Description</th><th>Transaction</th><th>Release / Hold Production</th><th>CDD as per PO</th><th>Equivalent Ex-Works CDD</th><th>Relevent CR Issue</th></tr>
                @foreach ($lines as $l)
                    <tr><td>{{ $l->serial_no }}</td><td>{{ $desc($l) }}</td><td>{{ $productCategories[$l->product_category_id] ?? '' }}</td><td>{{ $l->rel_cr_issue ? 'Release for M/g' : 'Hold' }}</td>
                        <td>{{ $d($l->cdd) }}</td><td>{{ $d($l->exworks_date) }}</td><td>{{ $l->rel_cr_issue }}</td></tr>
                @endforeach
            </table>
            <div class="foot"><span></span><span>{{ $wo->wo_no }}</span></div>

        @elseif ($doc === 'cr_a3')
            <h2>Annexure -3: Commercial and Shipping Information</h2>
            <h3 style="margin-top:0">1a) Commercial Terms</h3>
            @php([$left, $right] = $pairs($commercial) + [[], []])
            <div class="two">
                @foreach ([$left, $right] as $half)
                    <table><tr><th>Terms</th><th>Order Requirement</th></tr>@foreach ($half as $k => $v)<tr><td style="width:45%">{{ $k }}</td><td>{{ $v }}</td></tr>@endforeach</table>
                @endforeach
            </div>
            @include('sales::print.partials.milestones-ld')
            <h3>1b) Shipment Terms</h3>
            @php([$left, $right] = $pairs($shipment) + [[], []])
            <div class="two">
                @foreach ([$left, $right] as $half)
                    <table><tr><th>Terms</th><th>Order Requirement</th></tr>@foreach ($half as $k => $v)<tr><td style="width:45%">{{ $k }}</td><td>{{ $v }}</td></tr>@endforeach</table>
                @endforeach
            </div>
            <div class="foot"><span></span><span>{{ $wo->wo_no }}</span></div>

        @elseif ($doc === 'cr_a4')
            <h2>Annexure -4: Legal and Other Applicable Requirements</h2>
            <h3 style="margin-top:0">4a) Legal requirements identified based on the Work Order</h3>
            <table><tr><th style="width:50px">S.I.No</th><th>Legal Requirements</th></tr>
                @forelse ($cr->legalItems as $i => $x)<tr><td>{{ $i + 1 }}</td><td>{{ trim(($x->clause ? $x->clause.': ' : '').$x->requirement) }}@if ($x->document_ref) ({{ $x->document_ref }})@endif</td></tr>
                @empty<tr><td>1</td><td>N/A</td></tr>@endforelse
            </table>
            <h3>4b) Legal requirements identified based on Serial Numbers</h3>
            @php($flags = array_filter($cr->legal_flags ?? []))
            <table><tr><th>Serial Number</th><th>Description</th>@foreach ($legalFlags as $label)<th>{{ $label === 'Not applicable' ? 'NA' : $label }}</th>@endforeach<th>Relevent CR Issue</th></tr>
                @foreach ($lines as $l)
                    <tr><td>{{ $l->serial_no }}</td><td>{{ $desc($l) }}</td>@foreach ($legalFlags as $k => $label)<td>{{ ! empty($flags[$k]) || ($k === 'na' && ! $flags) ? 'Y' : '-' }}</td>@endforeach<td>{{ $l->rel_cr_issue }}</td></tr>
                @endforeach
            </table>
            <div class="foot"><span></span><span>{{ $wo->wo_no }}</span></div>

        @elseif ($doc === 'oa')
            <p style="margin-top:14px">We thank you for your valuable purchase order and the same is processed as per the details listed below,<br>Kindly refer the Order Acceptance Number in all future correspondences.</p>
            <h3>General Information</h3>
            <div class="two">
                <table><tr><th>PO / Amendment Number, Date</th><th>Receipt Date</th></tr>
                    <tr><td>{{ $wo->customer_po_no }}, {{ $d($wo->customer_po_date) }}</td><td>{{ $d($wo->po_receipt_date) }}</td></tr></table>
                <table class="info">
                    <tr><td>Customer</td><td>: {{ $wo->customer->company_name }}</td></tr>
                    <tr><td>Customer Code</td><td>: {{ $wo->customer->code }}</td></tr>
                    <tr><td>End User</td><td>: {{ $wo->endUser?->company_name }}</td></tr>
                    <tr><td>Project</td><td>: {{ $wo->project }}</td></tr>
                    <tr><td>Contracts Engineer</td><td>: {{ $contractEngineer }}</td></tr>
                </table>
            </div>
            <h3>Communication Information</h3>
            <table><tr><th style="width:33%">Sold To</th><th style="width:33%">Invoice To</th><th>Ship To ({{ $shipToCode }})</th></tr>
                <tr>@foreach ([$soldTo, $billTo, $shipTo] as $a)<td style="border:0">{!! implode('<br>', array_map('e', $a)) !!}</td>@endforeach</tr>
                <tr><th colspan="3">Notify Party (if applicable)</th></tr>
                <tr><td colspan="3" style="border:0">{!! $notifyParty ? implode('<br>', array_map('e', $notifyParty)) : '-' !!}</td></tr>
            </table>
            <h3>Manufacturing Schedule</h3>
            <div>Please refer attached manufacturing schedule for item wise details - Annexure 1.</div>
            <h3>Commercial Terms</h3>
            @php([$left, $right] = $pairs($commercial) + [[], []])
            <div class="two">
                @foreach ([$left, $right] as $half)
                    <table><tr><th>Terms</th><th>Order Requirement</th></tr>@foreach ($half as $k => $v)<tr><td style="width:45%">{{ $k }}</td><td>{{ $v }}</td></tr>@endforeach</table>
                @endforeach
            </div>
            @include('sales::print.partials.milestones-ld')
            <h3>Shipment Terms</h3>
            @php([$left, $right] = $pairs($shipment) + [[], []])
            <div class="two">
                @foreach ([$left, $right] as $half)
                    <table><tr><th>Terms</th><th>Order Requirement</th></tr>@foreach ($half as $k => $v)<tr><td style="width:45%">{{ $k }}</td><td>{{ $v }}</td></tr>@endforeach</table>
                @endforeach
            </div>
            @if ($wo->oa_remarks)<h3>Remarks</h3><div>{!! nl2br(e($wo->oa_remarks)) !!}</div>@endif
            <div class="foot"><span class="addr">{{ $address }}</span><span>FR/AE/011 Iss.1</span><span>{{ $wo->wo_no }}</span></div>

        @elseif ($doc === 'oa_a1')
            <h2>Annexure -1: Manufacturing Schedule</h2>
            <table><tr><th>S.I No.</th><th>PO Item</th><th>Serial Number</th><th>Tag / Part No</th><th>Description</th><th>Qty</th><th>Unit</th><th>PO Delivery</th><th>Accepted Delivery</th><th>Ship To</th><th>Mode of Shipment</th><th class="num">Unit Value {{ $currency }}</th><th class="num">Total Value {{ $currency }}</th></tr>
                @foreach ($lines as $i => $l)
                    <tr><td>{{ $i + 1 }}</td><td>{{ $l->po_sl_no }}</td><td>{{ $l->serial_no }}</td><td>{{ $l->tag_no ?? $l->part_no }}</td><td>{{ $desc($l) }}</td>
                        <td>{{ (float) $l->quantity }}</td><td>{{ $l->uom }}</td><td>{{ $d($l->cdd ?? $l->requested_delivery_date) }}</td><td>{{ $d($l->ack_delivery_date) }}</td>
                        <td>{{ $l->ship_to_code }}</td><td>{{ $l->despatch_mode }}</td><td class="num">{{ $money($l->unit_price) }}</td><td class="num">{{ $money($l->lineValue()) }}</td></tr>
                @endforeach
                <tr><td colspan="11" style="border:0"></td><td style="text-align:right">Total Value</td><td class="num"><strong>{{ $money($wo->linesValue()) }}</strong></td></tr>
            </table>
            <div class="foot"><span>FA/AE/011 Iss.01</span><span>{{ $wo->wo_no }}</span></div>

        @elseif ($doc === 'psl')
            <h3 style="margin-top:14px">Most recent issue No. of the listed Documents are cross referenced against corresponding contract review.</h3>
            <table><tr><th>Serial Number</th><th>Tag Number</th><th>Description</th><th>Spec. Rev. No.</th><th>Relevent CR Issue</th></tr>
                @foreach ($lines as $l)
                    <tr><td>{{ $l->serial_no }}</td><td>{{ $l->tag_no ?? ($l->kind === 'valve' ? '' : 'All') }}</td><td>{{ $desc($l) }}</td><td>{{ $l->spec_rev ?? 0 }}</td><td>{{ $l->rel_cr_issue }}</td></tr>
                @endforeach
            </table>
            <div class="foot"><span></span><span>{{ $wo->wo_no }}</span></div>
        @endif
    </div>
@endforeach

@if ($autoPrint)<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>@endif
</body>
</html>

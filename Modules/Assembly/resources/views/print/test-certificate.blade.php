@php $d = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->format('d-M-Y') : ''; @endphp
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>{{ $vtc->vtc_no }}</title>@include('assembly::print.partials.style')</head>
<body>
@include('assembly::print.partials.head')
<h1>Valve Test Certificate</h1>
<div class="ref">
    <span>Certificate ref no: {{ $vtc->vtc_no }}</span><span>Date: {{ $d($vtc->vtc_date) }}</span>
    <span>Customer: {{ $wo->company_name ?? '' }}</span><span>Customer PO: {{ $wo->customer_po_no ?? '' }} {{ $d($wo->customer_po_date ?? null) }}</span>
    <span>WO no: {{ $card->wo_no }}</span><span>Running card no: {{ $card->card_no }}</span>
    <span>Serial no: {{ $card->serial_no }}</span><span>Tag no: {{ $tag }}</span>
</div>
@if ($valve !== [])
    <section><h2>Valve details</h2><div class="kv">@foreach ($valve as $label => $value)<span>{{ $label }}: <strong>{{ $value }}</strong></span>@endforeach</div></section>
@endif
@foreach (['valve', 'material', 'fat', 'position'] as $k)
    @include('assembly::print.partials.tab', ['t' => $tabs[$k], 'v' => $data[$k] ?? []])
@endforeach
@include('assembly::print.partials.tab', ['t' => ['title' => $tabs['functional']['title'], 'f' => $tabs['functional']['f'], 'emp' => $tabs['functional']['emp'] ?? [], 'g' => $tabs['functional']['g']], 'v' => $data['functional'] ?? []])
<section>
    <h2>Additional inspection / testing</h2>
    <table>
        <thead><tr><th>Inspection / test</th><th>Reference document</th><th>Result</th></tr></thead>
        <tbody>@foreach ($checkNames as $k => $label)<tr><td>{{ $label }}</td><td>{{ $checks[$k]['ref_doc'] }}</td><td>{{ $checks[$k]['result'] }}</td></tr>@endforeach</tbody>
    </table>
</section>
<div class="sign"><span>Tested by</span><span>Quality</span><span>Customer / TPI</span></div>
</body>
</html>

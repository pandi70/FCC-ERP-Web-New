@php $d = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->format('d-M-Y') : ''; @endphp
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Running card {{ $card->card_no }}</title>@include('assembly::print.partials.style')</head>
<body>
@include('assembly::print.partials.head')
<h1>Assembly Running Card</h1>
<div class="ref">
    <span>Running card no: {{ $card->card_no }}</span><span>Date: {{ $d($card->card_date) }}</span>
    <span>Customer: {{ $wo->company_name ?? '' }}</span><span>WO no: {{ $card->wo_no }}</span>
    <span>Serial no: {{ $card->serial_no }}</span><span>Tag no: {{ $tag }}</span>
</div>
@if ($valve !== [])
    <section><h2>Valve details</h2><div class="kv">@foreach ($valve as $label => $value)<span>{{ $label }}: <strong>{{ $value }}</strong></span>@endforeach</div></section>
@endif
@foreach ($tabs as $k => $t)
    @include('assembly::print.partials.tab', ['t' => $t, 'v' => $data[$k] ?? []])
@endforeach
<div class="sign"><span>Assembly</span><span>Quality</span></div>
</body>
</html>

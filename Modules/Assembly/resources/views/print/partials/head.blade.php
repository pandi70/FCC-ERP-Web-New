<div class="bar" style="text-align:right;margin-bottom:10px"><button type="button" onclick="window.print()">Print</button></div>
<div class="head"><p>{{ $company['name'] }}<br>@foreach ($company['address'] as $line){{ $line }}<br>@endforeach</p><img src="{{ asset('images/fcc-logo.png') }}" alt="FCC"></div>

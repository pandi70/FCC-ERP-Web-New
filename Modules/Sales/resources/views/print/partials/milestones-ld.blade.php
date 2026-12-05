<h3>Milestone Payment</h3>
<table><tr><th style="width:80px">Milestone</th><th>Stage</th><th style="width:40%">Payment</th></tr>
    @forelse ($milestones as $m)<tr><td>{{ $m['code'] }}</td><td>{{ $m['stage'] }}</td><td>{{ $m['percent'] }}%</td></tr>
    @empty<tr><td colspan="3">N/A</td></tr>@endforelse
</table>
<h3>Delay Penalty (LD)</h3>
<table><tr><th>Delay Penalty Clause</th></tr>
    @forelse ($ld as $clause)<tr><td>{{ $clause }}</td></tr>@empty<tr><td>N/A</td></tr>@endforelse
</table>

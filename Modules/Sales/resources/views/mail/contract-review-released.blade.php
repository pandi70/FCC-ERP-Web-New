@php($wo = $contractReview->workOrder)
<p>Dear Engineering team,</p>
<p>The contract review of work order <strong>{{ $wo->wo_no }}</strong> is approved and released (issue {{ $contractReview->issue_no }}).</p>
<table cellpadding="4" style="border-collapse:collapse">
    <tr><td>Customer</td><td><strong>{{ $wo->customer->company_name }}</strong></td></tr>
    <tr><td>Customer PO</td><td>{{ $wo->customer_po_no }} dated {{ $wo->customer_po_date->format('d-m-Y') }}</td></tr>
    <tr><td>Project</td><td>{{ $wo->project }}</td></tr>
    <tr><td>Description of change</td><td>{{ $contractReview->revisions()->first()?->description }}</td></tr>
</table>
<p><a href="{{ route('sales.croe.show', $wo) }}">Open the contract review</a></p>
<p>FCC ERP</p>

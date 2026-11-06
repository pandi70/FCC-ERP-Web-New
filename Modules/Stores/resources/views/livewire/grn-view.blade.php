@php($qty = fn ($v) => (float) $v == 0.0 ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'))
<div>
    <div class="toolbar" style="margin-bottom:14px;justify-content:space-between">
        <a href="{{ route('stores.grns.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a>
        @if (Route::has('quality.inspections.edit') && auth()->user()->can('quality.gan.manage'))
            <a href="{{ route('quality.inspections.edit', $g) }}" class="btn btn-accent btn-sm"><i class="fa-solid fa-clipboard-check"></i> Goods Acceptance Note</a>
        @endif
    </div>
    <div class="welcome-banner">
        <div>
            <h2 class="wb-title">{{ $g->grn_no }} &middot; {{ $g->supplier_name }}</h2>
            <p class="wb-sub">GRN date {{ $g->grn_date->format('d-m-Y') }} &middot; PO {{ $g->po_no }}{{ $g->po_date ? ' dt '.$g->po_date->format('d-m-Y') : '' }} &middot; Invoice / DC {{ $g->invoice_no }}{{ $g->invoice_date ? ' dt '.$g->invoice_date->format('d-m-Y') : '' }}
                &middot; Gate {{ $g->gate_no }}{{ $g->gate_date ? ' dt '.$g->gate_date->format('d-m-Y') : '' }}@if ($transporter) &middot; {{ $transporter }}@endif @if ($g->lr_no) &middot; LR {{ $g->lr_no }}@endif &middot; raised by {{ $g->created_by_code }}</p>
            @if ($g->stores_remarks)<p class="wb-sub">Stores: {{ $g->stores_remarks }}</p>@endif
            @if ($g->qa_date)<p class="wb-sub">QA {{ $g->qa_date->format('d-m-Y') }} by {{ $g->qa_by_code }}@if ($g->qa_remarks) &middot; {{ $g->qa_remarks }}@endif</p>@endif
        </div>
        <span @class(['badge', 'badge-yellow' => $g->status === 0, 'badge-blue' => $g->status === 1, 'badge-green' => $g->status === 2, 'badge-gray' => $g->status === 3])>{{ $g->statusLabel() }}</span>
    </div>
    <div class="card">
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th class="num">S.no</th><th>Part number</th><th>Description</th><th>Batch / casting</th><th class="num">Received</th><th class="num">Accepted</th><th class="num">Quarantine</th><th class="num">Quar. accepted</th><th class="num">Cond. accepted</th><th class="num">Rework</th><th class="num">Reject</th><th class="num">Scrap</th><th class="num">NRDC</th><th class="num">Unit value</th></tr></thead>
                <tbody>
                @foreach ($g->lines as $l)
                    <tr><td class="num">{{ $l->line_no }}</td><td class="strong">{{ $l->part_number }}</td><td class="wrap">{{ \Illuminate\Support\Str::limit((string) $l->description, 60) }}</td><td>{{ $l->batch_no }}</td>
                        <td class="num">{{ $qty($l->qty_received) }}</td><td class="num">{{ $qty($l->qty_accepted) }}</td><td class="num">{{ $qty($l->qty_quarantine) }}</td><td class="num">{{ $qty($l->qty_quarantine_accepted) }}</td><td class="num">{{ $qty($l->qty_conditional) }}</td>
                        <td class="num">{{ $qty($l->qty_rework) }}</td><td class="num">{{ $qty($l->qty_rejected) }}</td><td class="num">{{ $qty($l->qty_scrap) }}</td><td class="num">{{ $qty($l->qty_nrdc) }}</td><td class="num">{{ number_format((float) $l->unit_value, 2) }}</td></tr>
                @endforeach
                </tbody>
                <tfoot><tr><td colspan="13" class="strong">Total value</td><td class="num strong">{{ number_format((float) $g->total_value, 2) }}</td></tr></tfoot>
            </table>
        </div>
    </div>
</div>

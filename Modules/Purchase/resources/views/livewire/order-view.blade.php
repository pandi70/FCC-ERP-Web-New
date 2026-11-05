@php
    $money = fn ($v) => \Modules\Sales\Support\Money::format($v);
    $tax = $po->taxes();
    $badge = ['requested' => ['badge-blue', 'Awaiting approval'], 'approved' => ['badge-green', 'Approved'], 'sent' => ['badge-green', 'Sent to supplier']];
    $flags = array_keys(array_filter(['Development' => $po->development, 'First article (sample)' => $po->sample_order, 'New product development' => $po->new_product_development, 'Premium price' => $po->premium_po]));
@endphp
<div>
    <div class="toolbar" style="margin-bottom:16px;justify-content:space-between">
        <a href="{{ route('purchase.orders.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to purchase orders</a>
        <div class="toolbar">
            <a href="{{ route('purchase.orders.print', $po) }}" target="_blank" class="btn btn-outline btn-sm"><i class="fa-solid fa-print"></i> Print</a>
            <a href="{{ route('purchase.orders.pdf', $po) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-file-pdf" style="color:#c62828"></i> Download PDF</a>
            @can('purchase.orders.create')
                @if ($po->editable())<a href="{{ route('purchase.orders.edit', $po) }}" class="btn btn-edit btn-sm"><i class="fa-solid fa-pen-to-square"></i> Modify</a>@endif
                @if ($po->amendable())<a href="{{ route('purchase.orders.edit', $po) }}" class="btn btn-edit btn-sm"><i class="fa-solid fa-code-branch"></i> Amend</a>@endif
            @endcan
            @can('purchase.orders.approve')
                @if ($po->status === 'open' && $po->approval_status === 'requested')
                    <button type="button" class="btn btn-accent btn-sm" wire:click="approve"
                        wire:confirm="{{ $bigPo ? 'PO value is greater than 5 lakhs. Do you wish to continue and approve '.$po->po_no.'?' : 'Approve '.$po->po_no.'?' }}"><i class="fa-solid fa-check"></i> Approve</button>
                @elseif ($po->status === 'open' && $po->approval_status === 'approved')
                    <button type="button" class="btn btn-accent btn-sm" wire:click="send" wire:confirm="Mark {{ $po->po_no }} as sent to the supplier?"><i class="fa-solid fa-paper-plane"></i> Send to supplier</button>
                @endif
            @endcan
        </div>
    </div>
    @if (session('status'))<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</div>@endif
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @error('po')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror

    <div class="welcome-banner" style="border-left-color:{{ $po->status !== 'open' ? '#94a3b8' : ($po->approval_status === 'requested' ? 'var(--accent)' : '#16a34a') }}">
        <div>
            <h2 class="wb-title">{{ $po->po_no }} &middot; {{ $po->supplier->name }}</h2>
            <p class="wb-sub">{{ $po->typeLabel() }} &middot; {{ config('fcc_purchase.po_for')[$po->po_for] ?? $po->po_for }} &middot; PO date {{ $po->po_date->format('d-m-Y') }}
                &middot; quote {{ $po->quote_ref }}{{ $po->quote_date ? ' dt '.$po->quote_date->format('d-m-Y') : '' }}
                @if ($po->nature_of_purchase)&middot; nature: {{ \Illuminate\Support\Facades\DB::table('pur_natures')->where('code', $po->nature_of_purchase)->value('description') ?? $po->nature_of_purchase }}@endif
                &middot; raised by {{ $po->creator?->name ?? $po->created_by_code }}{{ $po->approver ? ' · approved by '.$po->approver->name.' on '.$po->approved_at->format('d-m-Y') : '' }}</p>
            @if ($flags)<p class="wb-sub">{{ implode(' · ', $flags) }}</p>@endif
            @if ($po->amend_reason)<p class="wb-sub"><strong>Amendment:</strong> {{ DB::table('pur_amend_reasons')->where('code', $po->amend_reason_code)->value('description') ?? '' }} {{ $po->amend_reason }}
                @if ($po->amend_flags) &middot; changed: {{ collect($po->amend_flags)->map(fn ($f) => str_replace('_', ' ', $f))->implode(', ') }}@endif</p>@endif
        </div>
        <div class="toolbar">
            @if ($po->status !== 'open')
                <span class="badge badge-gray" style="font-size:13px">{{ ucfirst($po->status) }}</span>
            @else
                <span class="badge {{ $badge[$po->approval_status][0] }}" style="font-size:13px">{{ $badge[$po->approval_status][1] }}</span>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Part numbers</h2></div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th class="num">#</th><th>Part number</th><th>Description</th><th>UOM</th><th class="num">Qty</th><th class="num">Unit value</th><th>Due date</th><th class="num">Total ({{ $currency }})</th><th class="num">Received</th></tr></thead>
                <tbody>
                @foreach ($po->lines as $l)
                    <tr><td class="num">{{ $l->line_no }}</td><td class="strong">{{ $l->part_number }}</td><td>{{ $l->description }}</td><td>{{ $l->uom }}</td>
                        <td class="num">{{ rtrim(rtrim((string) $l->qty, '0'), '.') }}</td><td class="num">{{ number_format((float) $l->unit_value, 2) }}</td>
                        <td>{{ $l->due_date->format('d-m-Y') }}</td><td class="num">{{ $money($l->total_value) }}</td><td class="num">{{ rtrim(rtrim((string) $l->received_qty, '0'), '.') }}</td></tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr><td colspan="7" class="strong">PO total value</td><td class="num strong">{{ $money($po->total_value) }}</td><td></td></tr>
                    @foreach (['cgst' => 'CGST', 'sgst' => 'SGST', 'igst' => 'IGST', 'tcs' => 'TCS'] as $k => $label)
                        @if ((float) $po->{$k} > 0)<tr><td colspan="7">{{ $label }} {{ rtrim(rtrim((string) $po->{$k}, '0'), '.') }} %</td><td class="num">{{ $money($tax[$k]) }}</td><td></td></tr>@endif
                    @endforeach
                    <tr><td colspan="7" class="strong">Grand total ({{ $currency }})</td><td class="num strong">{{ $money($tax['grand']) }}</td><td></td></tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="form-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px">
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-handshake"></i>Commercial terms</h2></div>
            <div class="card-body">
                @forelse ($terms as $label => $value)<p><span class="muted">{{ $label }}:</span> {{ $value }}</p>@empty<p class="muted">None given.</p>@endforelse
                @if ($po->notes)<p style="margin-top:8px;white-space:pre-line"><span class="muted">Notes:</span> {{ $po->notes }}</p>@endif
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-location-dot"></i>Supplier and ship to</h2></div>
            <div class="card-body">
                <p class="strong">{{ $po->supplier->code }} &middot; {{ $po->supplier->name }}</p>
                <p class="muted">{{ $po->supplier->address }}, {{ $po->supplier->city }} {{ $po->supplier->pincode }} &middot; GST {{ $po->supplier->gst_no ?: '—' }}</p>
                <p style="margin-top:10px" class="strong">Ship to: {{ $po->ship_company }}</p>
                <p class="muted">{{ $po->ship_address1 }} {{ $po->ship_address2 }}, {{ $po->ship_city }}, {{ $po->ship_state }} {{ $po->ship_pincode }}, {{ $po->ship_country }}</p>
            </div>
        </div>
    </div>

    @if ($versions->count() > 1)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-code-branch"></i>Amendment history</h2></div>
            <table class="list">
                <thead><tr><th>PO no</th><th>PO date</th><th>Status</th><th class="num">Value</th><th>Amendment remarks</th></tr></thead>
                <tbody>
                @foreach ($versions as $v)
                    <tr @class(['strong' => $v->id === $po->id])><td><a href="{{ route('purchase.orders.show', $v->id) }}">{{ $v->po_no }}</a></td><td>{{ $v->po_date->format('d-m-Y') }}</td>
                        <td>{{ $v->status === 'open' ? ($badge[$v->approval_status][1] ?? $v->approval_status) : ucfirst($v->status) }}</td><td class="num">{{ $money($v->total_value) }}</td><td>{{ $v->amend_reason }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

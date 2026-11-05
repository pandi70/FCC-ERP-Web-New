<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @error('po')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror

    <div class="toolbar" style="margin-bottom:14px">
        @foreach (['requested' => 'Request for approval', 'approved' => 'Approved, to send'] as $k => $label)
            <button type="button" wire:click="$set('tab', '{{ $k }}')" @class(['btn btn-sm', 'btn-accent' => $tab === $k, 'btn-outline' => $tab !== $k])>
                {{ $label }} <span class="badge {{ $counts[$k] ? 'badge-red' : 'badge-gray' }}" style="margin-left:4px">{{ $counts[$k] }}</span></button>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-stamp"></i>{{ $tab === 'approved' ? 'Approved POs to send to the supplier' : 'POs awaiting approval' }} ({{ number_format($orders->total()) }})</h2></div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>PO no</th><th>PO date</th><th>Supplier</th><th>PO type</th><th>Raised by</th><th class="num">Lines</th><th class="num">Value</th><th class="num">Actions</th></tr></thead>
                <tbody>
                @forelse ($orders as $po)
                    <tr wire:key="ap-{{ $po->id }}">
                        <td class="strong"><a href="{{ route('purchase.orders.show', $po) }}">{{ $po->po_no }}</a>@if ($big[$po->id]) <span class="badge badge-yellow" title="Above 5 lakhs">&gt; 5 L</span>@endif</td>
                        <td>{{ $po->po_date->format('d-m-Y') }}</td>
                        <td>{{ $po->supplier->code }} &middot; {{ $po->supplier->name }}</td>
                        <td>{{ $po->typeLabel() }}</td>
                        <td>{{ $po->creator?->name ?? $po->created_by_code }}</td>
                        <td class="num">{{ $po->lines_count }}</td>
                        <td class="num">{{ $currencies[$po->currency_id] ?? '' }} {{ \Modules\Sales\Support\Money::format($po->total_value) }}</td>
                        <td class="num" style="white-space:nowrap">
                            <a href="{{ route('purchase.orders.print', $po) }}" target="_blank" class="btn btn-sm btn-outline" title="Preview"><i class="fa-solid fa-eye"></i></a>
                            @if ($tab === 'approved')
                                <button type="button" class="btn btn-sm btn-accent" wire:click="send({{ $po->id }})" wire:confirm="Mark {{ $po->po_no }} as sent to the supplier?"><i class="fa-solid fa-paper-plane"></i> Send</button>
                            @else
                                <button type="button" class="btn btn-sm btn-accent" wire:click="approve({{ $po->id }})"
                                    wire:confirm="{{ $big[$po->id] ? 'PO value is greater than 5 lakhs. Do you wish to continue and approve '.$po->po_no.'?' : 'Approve '.$po->po_no.'?' }}"><i class="fa-solid fa-check"></i> Approve</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-circle-check"></i>Nothing waiting.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())<div class="pager">{{ $orders->links('partials.pager') }}</div>@endif
    </div>
</div>

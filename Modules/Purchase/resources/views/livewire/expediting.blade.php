@php
    $qty = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
    $canEdit = Gate::allows('purchase.orders.create');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif

    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-truck-fast"></i>Supplier OA &amp; delivery date ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="PO no, part number, supplier, OA no"></div>
                <select class="form-control" wire:model.live="show">
                    <option value="pending">All pending lines</option>
                    <option value="overdue">Delivery date before today</option>
                    <option value="oa_pending">Supplier OA pending</option>
                    <option value="critical">Critical lines</option>
                </select>
            </div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>PO no</th><th class="num">S.no</th><th>Supplier</th><th>Part number</th><th class="num">Qty</th><th class="num">Pending</th><th>Due date</th>
                    <th>OA no / date</th><th>Supplier del. date</th><th>Material status</th><th>Delay reason</th><th class="num">Actions</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    @php
                        $expected = ($r->supplier_date ?? $r->due_date)?->format('Y-m-d');
                    @endphp
                    <tr wire:key="x-{{ $r->id }}" @style(['background:#fff7ed' => $lineId === $r->id])>
                        <td class="strong"><a href="{{ route('purchase.orders.show', $r->order_id) }}">{{ $r->po_no }}</a></td>
                        <td class="num">{{ $r->line_no }}</td>
                        <td>{{ $r->supplier_code }} &middot; {{ \Illuminate\Support\Str::limit($r->supplier_name, 28) }}</td>
                        <td>{{ $r->part_number }} @if ($r->critical)<span class="badge badge-red">Critical</span>@endif<br><small class="muted">{{ \Illuminate\Support\Str::limit((string) $r->description, 40) }}</small></td>
                        <td class="num">{{ $qty($r->qty) }}</td>
                        <td class="num">{{ $qty((float) $r->qty - (float) $r->received_qty) }}</td>
                        <td>{{ $r->due_date->format('d-m-Y') }}</td>
                        <td>@if ($r->oa_no){{ $r->oa_no }} <small class="muted">{{ $r->oa_date?->format('d-m-Y') }}</small>@else<span class="badge badge-yellow">OA pending</span>@endif</td>
                        <td @style(['color:#b91c1c;font-weight:600' => $expected < $today])>{{ $r->supplier_date?->format('d-m-Y') ?? '—' }}
                            @if ($r->supplier_date_history)<small class="muted" title="Earlier dates: {{ collect($r->supplier_date_history)->pluck('date')->implode(', ') }}">({{ count($r->supplier_date_history) }} change{{ count($r->supplier_date_history) > 1 ? 's' : '' }})</small>@endif</td>
                        <td>{{ $r->supplier_status }}</td>
                        <td>{{ $r->delay_reason }}</td>
                        <td class="num">@if ($canEdit)<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $r->id }})" title="Update"><i class="fa-solid fa-pen-to-square"></i></button>@endif</td>
                    </tr>
                    @if ($lineId === $r->id)
                        <tr wire:key="xe-{{ $r->id }}"><td colspan="12" style="background:#fffaf0">
                            <div class="fgrid">
                                <div class="form-group"><label>Supplier OA number</label><input type="text" class="form-control" maxlength="20" wire:model="form.oa_no"></div>
                                <div class="form-group"><label>OA date</label><input type="date" class="form-control" wire:model="form.oa_date">@error('form.oa_date')<span class="error">{{ $message }}</span>@enderror</div>
                                <div class="form-group"><label>Supplier delivery date</label><input type="date" class="form-control" wire:model="form.supplier_date">@if ((float) $r->received_qty > 0)<small class="muted">GRN raised: date cannot change</small>@endif</div>
                                <div class="form-group"><label>Material status</label><input type="text" class="form-control" maxlength="60" wire:model="form.supplier_status"></div>
                                <div class="form-group"><label>Reason for delay</label><input type="text" class="form-control" maxlength="22" wire:model="form.delay_reason"></div>
                                <div class="form-group"><label>LC / DAP / CT3</label><input type="text" class="form-control" maxlength="30" wire:model="form.lc_dap_ct3"></div>
                                <div class="form-group" style="grid-column:span 2"><label>Excess remarks</label><input type="text" class="form-control" maxlength="250" wire:model="form.excess_remarks"></div>
                            </div>
                            <div class="toolbar" style="justify-content:space-between;margin-top:10px">
                                <div class="toolbar">
                                    <label class="form-check"><input type="checkbox" wire:model="form.critical"> <span>Critical (expediting focus)</span></label>
                                    <label class="form-check"><input type="checkbox" wire:model="allLines"> <span>Apply to all lines of {{ $r->po_no }}</span></label>
                                </div>
                                <div class="toolbar">
                                    <button type="button" class="btn btn-outline btn-sm" wire:click="$set('lineId', null)">Cancel</button>
                                    <button type="button" class="btn btn-accent btn-sm" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Update</button>
                                </div>
                            </div>
                        </td></tr>
                    @endif
                @empty
                    <tr><td colspan="12"><div class="empty-state"><i class="fa-solid fa-truck-fast"></i>No pending PO lines.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

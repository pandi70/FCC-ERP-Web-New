@php
    $money = fn ($v) => \Modules\Sales\Support\Money::format($v);
    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : '';
    $state = function ($r) {
        return match (true) {
            $r->hod_status === 2 || $r->accounts_status === 2 => ['badge-red', 'Rejected'],
            $r->hod_status === null => ['badge-yellow', 'Function head approval'],
            $r->accounts_status === null => ['badge-blue', 'Accounts head approval'],
            (float) $r->paid < (float) $r->advance_amount => ['badge-blue', 'Payment pending'],
            default => ['badge-green', 'Paid'],
        };
    };
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif

    @if ($creating)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-money-bill-transfer"></i>Advance payment request</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group"><label>PO number *</label><input type="text" class="form-control" wire:model.live.debounce.500ms="form.po_no">
                        @if ($poRow)<small class="muted">{{ $poRow->supplier->code }} &middot; {{ $poRow->supplier->name }}</small>@elseif (($form['po_no'] ?? '') !== '')<small class="error">No approved open PO with this number</small>@endif
                        @error('form.po_no')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Basic amount *</label><input type="number" step="any" class="form-control" wire:model="form.basic_amount"></div>
                    <div class="form-group"><label>Other charges</label><input type="number" step="any" class="form-control" wire:model="form.other_amount"></div>
                    <div class="form-group"><label>Tax amount</label><input type="number" step="any" class="form-control" wire:model="form.tax_amount"></div>
                    <div class="form-group"><label>Total advance requested *</label><input type="number" step="any" class="form-control" wire:model="form.advance_amount">@error('form.advance_amount')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Proforma invoice no</label><input type="text" class="form-control" maxlength="30" wire:model="form.proforma_no"></div>
                    <div class="form-group"><label>Proforma invoice date</label><input type="date" class="form-control" wire:model="form.proforma_date"></div>
                    <div class="form-group" style="grid-column:span 2"><label>Remarks</label><input type="text" class="form-control" maxlength="100" wire:model="form.remarks"></div>
                </div>
                <div class="toolbar" style="justify-content:flex-end;margin-top:12px">
                    <button type="button" class="btn btn-outline" wire:click="$set('creating', false)">Cancel</button>
                    <button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-paper-plane"></i> Request</button>
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-money-bill-transfer"></i>Advance payment requests ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Request no, PO no, supplier"></div>
                <select class="form-control" wire:model.live="filter">
                    <option value="all">All</option><option value="hod">Function head approval pending</option><option value="accounts">Accounts head approval pending</option>
                    <option value="payment">Payment pending</option><option value="paid">Paid</option>
                </select>
                @can('purchase.orders.create')<button type="button" class="btn btn-accent btn-sm" wire:click="create"><i class="fa-solid fa-plus"></i> Request</button>@endcan
            </div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>Request no</th><th>Date</th><th>PO no</th><th>Supplier</th><th class="num">Advance</th><th class="num">Paid</th><th>Requested by</th><th>Status</th><th class="num">Actions</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    @php
                        [$cls, $label] = $state($r);
                    @endphp
                    <tr wire:key="ad-{{ $r->id }}">
                        <td class="strong">{{ $r->number }}</td><td>{{ $date($r->request_date) }}</td><td>{{ $r->po_no }}</td><td>{{ $r->supplier_code }} &middot; {{ $r->supplier_name }}</td>
                        <td class="num">{{ $money($r->advance_amount) }}</td><td class="num">{{ $money($r->paid) }}</td><td>{{ $r->requested_by }}</td>
                        <td><span class="badge {{ $cls }}">{{ $label }}</span></td>
                        <td class="num"><button type="button" class="btn btn-sm btn-edit" wire:click="open({{ $r->id }})" title="Open"><i class="fa-solid fa-chevron-down"></i></button></td>
                    </tr>
                    @if ($openId === $r->id)
                        <tr wire:key="ado-{{ $r->id }}"><td colspan="9" style="background:#fffaf0">
                            <div class="fgrid">
                                <div><span class="muted">Basic / other / tax:</span> {{ $money($r->basic_amount) }} / {{ $money($r->other_amount) }} / {{ $money($r->tax_amount) }}</div>
                                <div><span class="muted">Proforma:</span> {{ $r->proforma_no }} {{ $date($r->proforma_date) }}</div>
                                <div><span class="muted">Remarks:</span> {{ $r->remarks }}</div>
                                <div><span class="muted">Function head:</span> {{ $r->hod_status === null ? 'pending' : ($r->hod_status === 1 ? 'approved' : 'rejected').' by '.$r->hod_by.' on '.$date($r->hod_on) }} {{ $r->hod_remarks }}</div>
                                <div><span class="muted">Accounts head:</span> {{ $r->accounts_status === null ? 'pending' : ($r->accounts_status === 1 ? 'approved' : 'rejected').' by '.$r->accounts_by.' on '.$date($r->accounts_on) }} {{ $r->accounts_remarks }}</div>
                            </div>
                            @php
                                $stage = $r->hod_status === null ? 'hod' : ($r->hod_status === 1 && $r->accounts_status === null ? 'accounts' : null);
                            @endphp
                            @if ($stage && Gate::allows($stage === 'hod' ? 'purchase.advance.hod' : 'purchase.advance.accounts'))
                                <div class="toolbar" style="margin-top:10px">
                                    <input type="text" class="form-control" style="flex:1" maxlength="100" wire:model="remarks" placeholder="Remarks">
                                    <button type="button" class="btn btn-outline btn-sm" wire:click="decide('{{ $stage }}', false)" wire:confirm="Reject {{ $r->number }}?"><i class="fa-solid fa-xmark"></i> Reject</button>
                                    <button type="button" class="btn btn-accent btn-sm" wire:click="decide('{{ $stage }}', true)"><i class="fa-solid fa-check"></i> Approve as {{ $stage === 'hod' ? 'function head' : 'accounts head' }}</button>
                                </div>
                            @endif
                            @if ($r->accounts_status === 1)
                                <table class="list" style="margin-top:10px">
                                    <thead><tr><th>Payment date</th><th>Payment ref no</th><th class="num">Amount</th><th>Entered by</th></tr></thead>
                                    <tbody>
                                    @forelse ($payments as $p)<tr><td>{{ $date($p->payment_date) }}</td><td>{{ $p->reference }}</td><td class="num">{{ $money($p->amount) }}</td><td>{{ $p->entered_by }}</td></tr>
                                    @empty<tr><td colspan="4" class="muted">No payments yet.</td></tr>@endforelse
                                    </tbody>
                                </table>
                                @can('purchase.advance.accounts')
                                    <div class="toolbar" style="margin-top:8px;align-items:flex-start">
                                        <input type="date" class="form-control" style="max-width:170px" wire:model="payment.payment_date">
                                        <input type="text" class="form-control" style="max-width:200px" maxlength="30" wire:model="payment.reference" placeholder="Payment ref no">
                                        <div><input type="number" step="any" class="form-control" style="max-width:150px" wire:model="payment.amount" placeholder="Amount">@error('payment.amount')<span class="error">{{ $message }}</span>@enderror</div>
                                        <button type="button" class="btn btn-accent btn-sm" wire:click="addPayment"><i class="fa-solid fa-plus"></i> Add payment</button>
                                    </div>
                                @endcan
                            @endif
                        </td></tr>
                    @endif
                @empty
                    <tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-money-bill-transfer"></i>No advance requests.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

@php
    $money = fn ($v) => \Modules\Sales\Support\Money::format($v);
    $sel = fn (string $field, array $options, string $label, bool $required = false) => compact('field', 'options', 'label', 'required');
@endphp
<div>
    <div class="toolbar" style="margin-bottom:16px;justify-content:space-between">
        <a href="{{ route('sales.oa.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to order acknowledgement</a>
        <div class="toolbar">
            @if ($quote)
                <a href="{{ route('sales.quotes.edit', ['quote' => $quote, 'mode' => 'view']) }}" class="btn btn-sm btn-outline"><i class="fa-solid fa-file-invoice"></i> Quote {{ $quote->quote_no }}</a>
            @endif
            @if ($wo)
                @can('sales.croe.view')
                    <a href="{{ route('sales.croe.show', $wo) }}" class="btn btn-sm btn-accent"><i class="fa-solid fa-file-contract"></i> Contract review</a>
                @endcan
                <a href="{{ route('sales.oa.print', $wo) }}" target="_blank" class="btn btn-sm btn-primary"><i class="fa-solid fa-print"></i> Print OA</a>
                @if ($readOnly && $wo->status === 'open' && Gate::allows('sales.oa.update'))
                    <a href="{{ route('sales.oa.edit', $wo) }}" class="btn btn-sm btn-edit"><i class="fa-solid fa-pen-to-square"></i> Modify</a>
                @endif
            @endif
        </div>
    </div>

    @if ($notice)
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>
    @endif
    @if ($wo?->status === 'cancelled')
        <div class="alert alert-danger"><i class="fa-solid fa-ban"></i> This work order is cancelled.</div>
    @endif

    <fieldset @disabled($readOnly) style="border:0">
        <div class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-file-signature"></i>{{ $wo ? "Work order {$wo->wo_no}" : 'New order acknowledgement' }}</h2>
                @if ($wo)
                    <span class="badge badge-blue">OA issue {{ $wo->issue_no }} &middot; {{ $wo->stage() }}</span>
                @else
                    <span class="muted">The WO number (YY + running no. + WO type code) is made when you save.</span>
                @endif
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">WO type *</label>
                        <select class="form-control" wire:model.live="form.wo_type_id" @disabled($wo !== null)>
                            <option value="">— select —</option>
                            @foreach ($lists['wo_type'] as $id => $name) <option value="{{ $id }}">{{ $name }} ({{ $woTypeCodes[$id] ?? '?' }})</option> @endforeach
                        </select>
                        @error('form.wo_type_id') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">WO date *</label>
                        <input type="date" class="form-control" wire:model="form.wo_date">
                    </div>
                    <div class="form-group">
                        <label class="form-label">OA issue date *</label>
                        <input type="date" class="form-control" wire:model="form.issue_date">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Quote number</label>
                        <input type="text" class="form-control" disabled value="{{ $quote?->quote_no ?? '— no quote —' }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Customer *</label>
                        <select class="form-control" wire:model="form.customer_id">
                            <option value="">— select —</option>
                            @foreach ($customers as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                        @error('form.customer_id') <span class="error">{{ $message }}</span> @enderror
                        @if (! $wo && $quote?->customer && ! $quote->customer->customer_id && Gate::allows('core.customers.create'))
                            <button type="button" class="btn btn-link" style="margin-top:4px" wire:click="registerFromQuote('customer')">
                                <i class="fa-solid fa-user-plus"></i> Register "{{ $quote->customer->name }}" as customer
                            </button>
                        @endif
                    </div>
                    <div class="form-group">
                        <label class="form-label">End user</label>
                        <select class="form-control" wire:model="form.end_user_id">
                            <option value="">—</option>
                            @foreach ($customers as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                        @if (! $wo && $quote?->endUser && ! $quote->endUser->customer_id && Gate::allows('core.customers.create'))
                            <button type="button" class="btn btn-link" style="margin-top:4px" wire:click="registerFromQuote('end_user')">
                                <i class="fa-solid fa-user-plus"></i> Register "{{ $quote->endUser->name }}" as customer
                            </button>
                        @endif
                    </div>
                    <div class="form-group wide">
                        <label class="form-label">Project</label>
                        <input type="text" class="form-control" wire:model="form.project">
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-file-contract"></i>LOI and customer PO</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">LOI number *</label>
                        <input type="text" class="form-control" wire:model="form.loi_no">
                        @error('form.loi_no') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">LOI date</label>
                        <input type="date" class="form-control" wire:model="form.loi_date">
                    </div>
                    <div class="form-group">
                        <label class="form-label">PO number *</label>
                        <input type="text" class="form-control" wire:model="form.customer_po_no">
                        @error('form.customer_po_no') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">PO date *</label>
                        <input type="date" class="form-control" wire:model="form.customer_po_date">
                        @error('form.customer_po_date') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">PO receipt date *</label>
                        <input type="date" class="form-control" wire:model="form.po_receipt_date">
                        @error('form.po_receipt_date') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Customer delivery date</label>
                        <input type="date" class="form-control" wire:model="form.customer_delivery_date">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kind attention</label>
                        <input type="text" class="form-control" wire:model="form.kind_attention">
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-indian-rupee-sign"></i>Order value and classification</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @foreach ([$sel('item_desc_id', $lists['item_desc'], 'Item description'), $sel('currency_id', $lists['currency'], 'Currency', true),
                               $sel('region_id', $lists['region'], 'Region'), $sel('industry_id', $lists['industry'], 'Industry segment'),
                               $sel('market_segment_id', $lists['market_segment'], 'Market segment'), $sel('transaction_category_id', $lists['trans_category'], 'Transaction category'),
                               $sel('transaction_type_id', $lists['trans_type'], 'Transaction type'), $sel('order_intake_account_id', $lists['intake'], 'Order intake account')] as $s)
                        <div class="form-group">
                            <label class="form-label">{{ $s['label'] }}{{ $s['required'] ? ' *' : '' }}</label>
                            <select class="form-control" wire:model="form.{{ $s['field'] }}">
                                <option value="">—</option>
                                @foreach ($s['options'] as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                            </select>
                            @error('form.'.$s['field']) <span class="error">{{ $message }}</span> @enderror
                        </div>
                    @endforeach
                    <div class="form-group">
                        <label class="form-label">Exchange factor *</label>
                        <input type="number" step="0.0001" class="form-control" wire:model="form.exchange_factor">
                        @error('form.exchange_factor') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Valve quantity *</label>
                        <input type="number" min="0" class="form-control" wire:model="form.valve_qty">
                        @error('form.valve_qty') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Spare quantity *</label>
                        <input type="number" min="0" class="form-control" wire:model="form.spare_qty">
                        @error('form.spare_qty') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Total order value *</label>
                        <input type="number" step="0.01" class="form-control" wire:model="form.total_value">
                        @error('form.total_value') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Inter company</label>
                        <input type="text" class="form-control" maxlength="4" wire:model="form.inter_company">
                    </div>
                    <div class="form-group">
                        <label class="form-label">CRM reference</label>
                        <input type="text" class="form-control" wire:model="form.crm_reference">
                        @error('form.crm_reference') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group" style="align-self:end">
                        <label class="form-check"><input type="checkbox" wire:model="form.scrap_order"> <span>Scrap invoice order</span></label>
                    </div>
                </div>

                @if ($isService)
                    <div class="alert alert-info" style="margin-top:6px"><i class="fa-solid fa-screwdriver-wrench"></i> Service order: give the location and who supplies it.</div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Location *</label>
                            <select class="form-control" wire:model="form.service_inhouse">
                                <option value="">—</option><option value="1">In-house</option><option value="0">Site</option>
                            </select>
                            @error('form.service_inhouse') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="form-group">
                            <label class="form-label">Supplied by *</label>
                            <select class="form-control" wire:model="form.service_supplied_by_fcc">
                                <option value="">—</option><option value="1">FCC</option><option value="0">Others</option>
                            </select>
                            @error('form.service_supplied_by_fcc') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="form-group">
                            <label class="form-label">BOM required</label>
                            <select class="form-control" wire:model="form.service_bom_required">
                                <option value="">—</option><option value="1">Yes</option><option value="0">No</option>
                            </select>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-users"></i>Team</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @foreach (['app_engineer_id' => 'Application engineer *', 'contract_engineer_id' => 'Contract engineer', 'project_engineer_id' => 'Project engineer',
                               'som_id' => 'SOM', 'inspection_engineer_id' => 'Inspection', 'external_sales_id' => 'External sales', 'sales_director_id' => 'Sales director'] as $field => $label)
                        <div class="form-group">
                            <label class="form-label">{{ $label }}</label>
                            <select class="form-control" wire:model="form.{{ $field }}">
                                <option value="">—</option>
                                @foreach ($users as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                            </select>
                            @error('form.'.$field) <span class="error">{{ $message }}</span> @enderror
                        </div>
                    @endforeach
                    <div class="form-group wide">
                        <label class="form-label">Remarks (printed on the OA)</label>
                        <textarea class="form-control" rows="2" wire:model="form.oa_remarks"></textarea>
                    </div>
                </div>
            </div>
        </div>
    </fieldset>

    @if ($wo && $wo->poHistory->isNotEmpty())
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i>Earlier customer PO details</h2></div>
            <div class="table-wrap">
                <table class="list">
                    <thead><tr><th>PO number</th><th>PO date</th><th>Receipt date</th><th>Replaced on</th><th>By</th></tr></thead>
                    <tbody>
                    @foreach ($wo->poHistory as $h)
                        <tr><td>{{ $h->po_no }}</td><td>{{ $h->po_date?->format('d-m-Y') }}</td><td>{{ $h->po_receipt_date?->format('d-m-Y') }}</td><td>{{ $h->created_at->format('d-m-Y') }}</td><td>{{ $h->changedBy?->name }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @unless ($readOnly)
        <div class="form-actions" style="align-items:center">
            @if ($wo)
                <label class="form-check" style="margin-right:auto"><input type="checkbox" wire:model="reissue"> <span>Re-issue the OA to the customer (issue {{ $wo->issue_no + 1 }})</span></label>
                @if (! in_array($wo->contractReview?->stage, ['approved'], true))
                    <button type="button" class="btn btn-danger" wire:click="cancelOrder" wire:confirm="Cancel work order {{ $wo->wo_no }}?">Cancel order</button>
                @endif
            @endif
            <a href="{{ route('sales.oa.index') }}" class="btn btn-outline">Clear</a>
            <button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> {{ $wo ? 'Modify' : 'Save & generate WO number' }}</button>
        </div>
    @endunless
</div>

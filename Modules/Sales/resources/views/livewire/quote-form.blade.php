@php
    $sel = function (string $field, array $options, string $label, bool $required = false, bool $live = false) {
        return compact('field', 'options', 'label', 'required', 'live');
    };
@endphp
<div x-data="{ tab: 'general' }">
    <div class="toolbar" style="margin-bottom:16px;justify-content:space-between">
        <a href="{{ route('sales.quotes.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to quote register</a>
        @if ($quote)
            <div class="toolbar">
                @if ($quote->is_draft)
                    <span class="badge badge-red" style="font-size:.8rem">Draft (not yet saved as a quote)</span>
                @endif
                @if ($quote->workOrder)
                    <a href="{{ route('sales.oa.edit', $quote->workOrder) }}" class="btn btn-sm btn-edit"><i class="fa-solid fa-file-signature"></i> WO {{ $quote->workOrder->wo_no }}</a>
                @elseif (! $quote->is_draft && Gate::allows('sales.oa.create'))
                    <a href="{{ route('sales.oa.create', ['quote' => $quote->id]) }}" class="btn btn-sm btn-accent"><i class="fa-solid fa-file-signature"></i> Order acknowledgement</a>
                @endif
                @if ($readOnly && Gate::allows('sales.quotes.update'))
                    <a href="{{ route('sales.quotes.edit', $quote) }}" class="btn btn-sm btn-edit"><i class="fa-solid fa-pen-to-square"></i> Modify</a>
                @endif
            </div>
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->count() }} field(s) need attention: {{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-header" style="justify-content:flex-start;gap:6px">
            <h2 style="margin-right:12px"><i class="fa-solid fa-file-invoice"></i>{{ $quote ? ($quote->quote_no ?? 'Draft #'.$quote->id) : 'New quote' }}</h2>
            @foreach (['general' => 'General', 'product' => 'Product', 'revision' => 'Revision'] as $key => $label)
                <button type="button" class="btn btn-sm" :class="tab === '{{ $key }}' ? 'btn-primary' : 'btn-outline'" @click="tab = '{{ $key }}'">{{ $label }}</button>
            @endforeach
        </div>

        <fieldset @disabled($readOnly) style="border:0">
            {{-- GENERAL --}}
            <div x-show="tab === 'general'" class="card-body">
                <h3 class="muted" style="font-size:.74rem;text-transform:uppercase;margin-bottom:8px">Enquiry</h3>
                <div class="form-grid">
                    @foreach ([$sel('proposal_type_id', $lists['quote_type'], 'Proposal type', true), $sel('trade_type_id', $lists['trade_type'], 'Export / domestic', true),
                               $sel('enquiry_type_id', $lists['order_type'], 'Type of order', true), $sel('mode_of_enquiry_id', $lists['mode'], 'Mode of enquiry', true),
                               $sel('industry_id', $lists['industry'], 'Industry segment')] as $s)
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
                        <label class="form-label">Customer enquiry ref. *</label>
                        <input type="text" class="form-control" wire:model="form.customer_enquiry_ref">
                        @error('form.customer_enquiry_ref') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Enquiry date</label>
                        <input type="date" class="form-control" wire:model="form.enquiry_date">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Enquiry receipt date *</label>
                        <input type="date" class="form-control" wire:model.live="form.enquiry_receipt_date">
                        @error('form.enquiry_receipt_date') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Due date for submission *</label>
                        <input type="date" class="form-control" wire:model.live="form.due_date">
                        @error('form.due_date') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group wide">
                        <label class="form-label">Project *</label>
                        <input type="text" class="form-control" wire:model="form.project">
                        @error('form.project') <span class="error">{{ $message }}</span> @enderror
                    </div>
                </div>

                <h3 class="muted" style="font-size:.74rem;text-transform:uppercase;margin:6px 0 8px">Customer, EPC, end user</h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Customer *</label>
                        <select class="form-control" wire:model="form.customer_id">
                            <option value="">— select quote customer —</option>
                            @foreach ($quoteCustomers as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                        @error('form.customer_id') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">EPC</label>
                        <select class="form-control" wire:model="form.epc_id" @disabled($form['epc_tba'] || $form['epc_na'])>
                            <option value="">—</option>
                            @foreach ($quoteCustomers as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                        <div>
                            <label class="form-check"><input type="checkbox" wire:model.live="form.epc_tba"> <span>TBA</span></label>
                            <label class="form-check"><input type="checkbox" wire:model.live="form.epc_na"> <span>NA</span></label>
                        </div>
                        @error('form.epc_id') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">End user</label>
                        <select class="form-control" wire:model="form.end_user_id" @disabled($form['end_user_tba'])>
                            <option value="">—</option>
                            @foreach ($quoteCustomers as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                        </select>
                        <label class="form-check"><input type="checkbox" wire:model.live="form.end_user_tba"> <span>TBA</span></label>
                        @error('form.end_user_id') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    @can('sales.quote-customers.create')
                        <div class="form-group" style="align-self:center">
                            <a href="{{ route('sales.quote-customers.create') }}" target="_blank" class="btn btn-outline btn-sm"><i class="fa-solid fa-plus"></i> New quote customer</a>
                        </div>
                    @endcan
                </div>

                <h3 class="muted" style="font-size:.74rem;text-transform:uppercase;margin:6px 0 8px">Team</h3>
                <div class="form-grid">
                    @foreach (['application_engineer_id' => 'Application engineer *', 'team_leader_id' => 'Application team leader', 'external_sales_id' => 'External sales'] as $field => $label)
                        <div class="form-group">
                            <label class="form-label">{{ $label }}</label>
                            <select class="form-control" wire:model="form.{{ $field }}">
                                <option value="">—</option>
                                @foreach ($users as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                            </select>
                            @error('form.'.$field) <span class="error">{{ $message }}</span> @enderror
                        </div>
                    @endforeach
                </div>

                <h3 class="muted" style="font-size:.74rem;text-transform:uppercase;margin:6px 0 8px">Submission and status</h3>
                <div class="form-grid">
                    @foreach ([$sel('submission_type_id', $lists['submission'], 'Submission type'), $sel('enquiry_status_id', $lists['status'], 'Enquiry status', true),
                               $sel('delay_reason_id', $lists['lost_reason'], 'Reason for delay'), $sel('order_expected_id', $lists['yes_no_tba'], 'Order expected'),
                               $sel('emd_applicable_id', $lists['yes_no'], 'EMD applicable')] as $s)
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
                        <label class="form-label">Date of submission</label>
                        <input type="date" class="form-control" wire:model.live="form.submission_date">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Days overdue</label>
                        <input type="text" class="form-control" value="{{ $daysOverdue }}" disabled @style(['color:#b91c1c;font-weight:700' => $daysOverdue > 0])>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Winning probability %</label>
                        <input type="number" min="0" max="100" class="form-control" wire:model="form.winning_probability">
                        @error('form.winning_probability') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Expected order date</label>
                        <input type="date" class="form-control" wire:model="form.expected_order_date">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Expected delivery (weeks)</label>
                        <input type="number" min="0" class="form-control" wire:model="form.expected_delivery_weeks">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Expected shipment date</label>
                        <input type="date" class="form-control" wire:model="form.expected_shipment_date">
                    </div>
                    @foreach (['winning_probability_text' => 'Reason for winning probability', 'opportunities' => 'Opportunities', 'risk_assessment' => 'Risk assessment',
                               'explanation' => 'Explanation', 'order_lost_analysis' => 'Order lost analysis', 'notes' => 'Notes'] as $field => $label)
                        <div class="form-group">
                            <label class="form-label">{{ $label }}</label>
                            <input type="text" class="form-control" wire:model="form.{{ $field }}">
                            @error('form.'.$field) <span class="error">{{ $message }}</span> @enderror
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- PRODUCT --}}
            <div x-show="tab === 'product'" class="card-body">
                <div class="form-grid">
                    @foreach (['valve_line_items' => 'Valve line items', 'spare_line_items' => 'Spare line items', 'valve_qty' => 'Valve quantity', 'spare_qty' => 'Spare quantity'] as $field => $label)
                        <div class="form-group">
                            <label class="form-label">{{ $label }}</label>
                            <input type="number" min="0" class="form-control" wire:model.live.debounce.500ms="form.{{ $field }}">
                            @error('form.'.$field) <span class="error">{{ $message }}</span> @enderror
                        </div>
                    @endforeach
                    <div class="form-group">
                        <label class="form-label">Total line items / total qty</label>
                        <input type="text" class="form-control" disabled value="{{ (int) $form['valve_line_items'] + (int) $form['spare_line_items'] }} / {{ (int) $form['valve_qty'] + (int) $form['spare_qty'] }}">
                    </div>
                    @foreach ([$sel('currency_id', $lists['currency'], 'Currency quoted', true), $sel('new_design_id', $lists['yes_no'], 'New design'),
                               $sel('npd_requirement_id', $lists['yes_no'], 'NPD requirement'), $sel('ga_drawing_id', $lists['yes_no_tba'], 'GA drawing')] as $s)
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
                        <label class="form-label">NPD due date</label>
                        <input type="date" class="form-control" wire:model="form.npd_due_date">
                        @error('form.npd_due_date') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Total value *</label>
                        <input type="number" step="0.001" class="form-control" wire:model="form.total_value">
                        @error('form.total_value') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Exchange factor *</label>
                        <input type="number" step="0.0001" class="form-control" wire:model="form.exchange_factor">
                        @error('form.exchange_factor') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Expected gross margin %</label>
                        <input type="number" step="0.01" class="form-control" wire:model="form.expected_margin_pct">
                        @error('form.expected_margin_pct') <span class="error">{{ $message }}</span> @enderror
                    </div>
                </div>

                <h3 class="muted" style="font-size:.74rem;text-transform:uppercase;margin:6px 0 8px">Certifications</h3>
                <div class="perm-grid" style="grid-template-columns:repeat(auto-fill,minmax(160px,1fr));margin-bottom:14px">
                    @foreach ($certificationList as $key => $label)
                        <label class="form-check"><input type="checkbox" wire:model="certifications" value="{{ $key }}"> <span>{{ $label }}</span></label>
                    @endforeach
                </div>

                <div class="dash-bottom-grid" style="grid-template-columns:1fr 1fr">
                    <div>
                        <div class="toolbar" style="justify-content:space-between;margin-bottom:6px">
                            <h3 style="font-size:.85rem">Quantity by series</h3>
                            @unless ($readOnly)<button type="button" class="btn btn-outline btn-sm" wire:click="addSeries"><i class="fa-solid fa-plus"></i> Add</button>@endunless
                        </div>
                        <table class="list">
                            <thead><tr><th>Series</th><th>Qty</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($series as $i => $row)
                                <tr wire:key="series-{{ $i }}">
                                    <td>
                                        <select class="form-control" wire:model="series.{{ $i }}.series_id">
                                            <option value="">—</option>
                                            @foreach ($lists['series'] as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                                        </select>
                                        @error("series.$i.series_id") <span class="error">{{ $message }}</span> @enderror
                                    </td>
                                    <td><input type="number" min="1" class="form-control" wire:model="series.{{ $i }}.quantity">@error("series.$i.quantity") <span class="error">{{ $message }}</span> @enderror</td>
                                    <td>@unless ($readOnly)<button type="button" class="btn btn-sm btn-danger" wire:click="removeSeries({{ $i }})"><i class="fa-solid fa-trash"></i></button>@endunless</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="muted">None.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div>
                        <div class="toolbar" style="justify-content:space-between;margin-bottom:6px">
                            <h3 style="font-size:.85rem">Payment terms (total {{ $paymentTotal }}%)</h3>
                            @unless ($readOnly)<button type="button" class="btn btn-outline btn-sm" wire:click="addPaymentTerm"><i class="fa-solid fa-plus"></i> Add</button>@endunless
                        </div>
                        @error('paymentTerms') <span class="error">{{ $message }}</span> @enderror
                        <table class="list">
                            <thead><tr><th>Payment term</th><th>%</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($paymentTerms as $i => $row)
                                <tr wire:key="pt-{{ $i }}">
                                    <td>
                                        <select class="form-control" wire:model="paymentTerms.{{ $i }}.payment_term_id">
                                            <option value="">—</option>
                                            @foreach ($lists['payment_terms'] as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                                        </select>
                                        @error("paymentTerms.$i.payment_term_id") <span class="error">{{ $message }}</span> @enderror
                                    </td>
                                    <td><input type="number" step="0.01" class="form-control" wire:model.live.debounce.500ms="paymentTerms.{{ $i }}.percent">@error("paymentTerms.$i.percent") <span class="error">{{ $message }}</span> @enderror</td>
                                    <td>@unless ($readOnly)<button type="button" class="btn btn-sm btn-danger" wire:click="removePaymentTerm({{ $i }})"><i class="fa-solid fa-trash"></i></button>@endunless</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="muted">None.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- REVISION --}}
            <div x-show="tab === 'revision'" class="card-body">
                <table class="list" style="margin-bottom:14px">
                    <thead><tr><th>Revision no</th><th>Revision date</th><th>Description of change</th><th>By</th></tr></thead>
                    <tbody>
                    @forelse ($quote?->revisions ?? [] as $rev)
                        <tr><td class="strong">{{ $rev->revision_no }}</td><td>{{ $rev->revision_date->format('d-m-Y') }}</td><td>{{ $rev->description }}</td><td>{{ $rev->author?->name }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="muted">No revisions.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @if ($quote && ! $readOnly)
                    <div class="form-group" style="max-width:640px">
                        <label class="form-label">New revision {{ ($quote->revisions->max('revision_no') ?? 0) + 1 }} - description of change</label>
                        <input type="text" class="form-control" wire:model="revisionNote" maxlength="255" placeholder="Filled in = a revision row is added when you save">
                    </div>
                @endif
            </div>
        </fieldset>
    </div>

    @unless ($readOnly)
        <div class="form-actions">
            <a href="{{ route('sales.quotes.index') }}" class="btn btn-outline">Cancel</a>
            @if (! $quote || $quote->is_draft)
                <button type="button" class="btn btn-outline" wire:click="saveDraft"><i class="fa-regular fa-floppy-disk"></i> Save as draft</button>
            @endif
            <button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> {{ $quote && ! $quote->is_draft ? 'Modify' : 'Save' }}</button>
        </div>
    @endunless
</div>

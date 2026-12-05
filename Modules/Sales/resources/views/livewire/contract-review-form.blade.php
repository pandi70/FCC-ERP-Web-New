@php
    $money = fn ($v) => \Modules\Sales\Support\Money::format($v);
    $sel = 'sales::livewire.partials.select';
    $tick = 'sales::livewire.partials.section-tick';
    $editable = ! $readOnly;
    $stageBadge = ['new' => ['badge-gray', 'Not started'], 'draft' => ['badge-yellow', 'Draft'], 'completed' => ['badge-blue', 'CR complete - awaiting approval'], 'approved' => ['badge-green', 'Approved']];
    $lineModels = $wo->lines->keyBy('id');
@endphp
<div x-data="{ tab: 'general', tech: 'serials', comm: 'ld' }">
    <div class="toolbar" style="margin-bottom:16px;justify-content:space-between">
        <a href="{{ route('sales.croe.index', ['mode' => $cr && $cr->stage !== 'new' ? 'modify' : 'new']) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to contract review</a>
        <div class="toolbar">
            @can('sales.oa.view')
                <a href="{{ route('sales.oa.edit', ['workOrder' => $wo, 'mode' => 'view']) }}" class="btn btn-sm btn-outline"><i class="fa-solid fa-file-signature"></i> OA {{ $wo->wo_no }}</a>
                <a href="{{ route('sales.oa.print', $wo) }}" target="_blank" class="btn btn-sm btn-outline"><i class="fa-solid fa-print"></i> Print</a>
            @endcan
            @if ($cr && $readOnly && $cr->isEditable() && Gate::allows('sales.croe.update'))
                <a href="{{ route('sales.croe.show', $wo) }}" class="btn btn-sm btn-edit"><i class="fa-solid fa-pen-to-square"></i> Modify</a>
            @endif
        </div>
    </div>

    @if ($notice)
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>
    @endif
    @foreach (['conflict', 'stage', 'description', 'reason', 'work_order', 'excel', 'upload'] as $key)
        @error($key) <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div> @enderror
    @endforeach
    @if ($errors->has('sections') || $errors->has('items'))
        <div class="alert alert-danger" style="display:block">
            <ul style="margin-left:18px">@foreach (array_merge($errors->get('sections'), $errors->get('items')) as $m)<li>{{ $m }}</li>@endforeach</ul>
        </div>
    @elseif ($errors->any() && ! $errors->has('completeNote') && ! $errors->has('reworkReason'))
        <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> Some fields need attention: {{ $errors->first() }}</div>
    @endif

    @if (! $cr)
        <div class="card"><div class="card-body"><div class="empty-state">
            <i class="fa-solid fa-file-contract"></i>The contract review of {{ $wo->wo_no }} has not been started.
            @can('sales.croe.update')
                <div style="margin-top:12px"><a href="{{ route('sales.croe.index', ['mode' => 'new']) }}" class="btn btn-accent btn-sm">Start it from the New list</a></div>
            @endcan
        </div></div></div>
    @else
        <div class="welcome-banner" style="border-left-color:{{ $cr->stage === 'approved' ? '#16a34a' : ($cr->rework ? '#dc2626' : 'var(--accent)') }}">
            <div>
                <h2 class="wb-title">{{ $wo->wo_no }} &middot; {{ $wo->customer->company_name }}</h2>
                <p class="wb-sub">LOI {{ $wo->loi_no }} &middot; PO {{ $wo->customer_po_no }} &middot; {{ $wo->valve_qty }} valve(s), {{ $wo->spare_qty }} spare(s) &middot; {{ $currencyCode }} {{ $money($wo->total_value) }} &middot; {{ $wo->lines->count() }} serial no(s)</p>
                @if ($cr->rework)<p class="wb-sub" style="color:#b91c1c"><strong>Returned for rework:</strong> {{ $cr->rework_reason }}</p>@endif
            </div>
            <div class="toolbar">
                <span class="badge {{ $stageBadge[$cr->stage][0] }}" style="font-size:13px">{{ $stageBadge[$cr->stage][1] }}</span>
                <span class="badge badge-gray" style="font-size:13px">{{ $cr->issue_no ? 'Approved issue '.$cr->issue_no : 'No issue yet' }}</span>
            </div>
        </div>

        <div class="card">
            <div class="card-header" style="gap:6px;justify-content:flex-start">
                @foreach (['general' => 'General information', 'revision' => 'Revision control', 'tech' => 'Technical requirement-1', 'legal' => 'Legal', 'cdd' => 'CDD', 'commercial' => 'Commercial & shipping'] as $key => $label)
                    <button type="button" class="btn btn-sm" :class="tab === '{{ $key }}' ? 'btn-primary' : 'btn-outline'" @click="tab = '{{ $key }}'">{{ $label }}</button>
                @endforeach
            </div>

            <fieldset @disabled($readOnly) style="border:0">
            {{-- 1. GENERAL INFORMATION (read only) --}}
            <div x-show="tab === 'general'" class="card-body">
                <p class="muted" style="margin-bottom:10px">Order acknowledgement details (read only). Change them on the order acknowledgement.</p>
                <div class="form-grid">
                    @foreach ([
                        'WO number' => $wo->wo_no, 'WO date' => $wo->wo_date->format('d-m-Y'), 'OA issue' => $wo->issue_no.' / '.$wo->issue_date->format('d-m-Y'),
                        'Quote' => $wo->quote?->quote_no ?? '—', 'Customer' => $wo->customer->company_name, 'End user' => $wo->endUser?->company_name ?? '—',
                        'Project' => $wo->project ?? '—', 'LOI' => $wo->loi_no.($wo->loi_date ? ' / '.$wo->loi_date->format('d-m-Y') : ''),
                        'Customer PO' => $wo->customer_po_no.' / '.$wo->customer_po_date->format('d-m-Y'), 'PO received' => $wo->po_receipt_date->format('d-m-Y'),
                        'Valve / spare qty' => $wo->valve_qty.' / '.$wo->spare_qty, 'Order value' => $currencyCode.' '.$money($wo->total_value),
                        'Application engineer' => $wo->appEngineer?->name ?? '—', 'Customer delivery' => $wo->customer_delivery_date?->format('d-m-Y') ?? '—',
                    ] as $label => $value)
                        <div><span class="muted">{{ $label }}</span><br><strong>{{ $value }}</strong></div>
                    @endforeach
                </div>
                <div class="form-grid" style="margin-top:14px">
                    <div class="form-group">
                        <label class="form-label">CR date *</label>
                        <input type="date" class="form-control" wire:model="form.cr_date">
                        @error('form.cr_date') <span class="error">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>

            {{-- 2. REVISION CONTROL --}}
            <div x-show="tab === 'revision'" class="card-body">
                <h3 style="font-size:13px;margin-bottom:6px">CR revision history</h3>
                <table class="list" style="margin-bottom:16px">
                    <thead><tr><th>Issue</th><th>Issue date</th><th>Description of change</th><th>Clauses</th><th>Prepared by</th><th>Approved by</th></tr></thead>
                    <tbody>
                    @forelse ($cr->revisions as $r)
                        <tr><td class="strong">{{ $r->issue_no }}</td><td>{{ $r->issue_date->format('d-m-Y') }}</td><td>{{ $r->description }}</td><td>{{ $r->clauses }}</td>
                            <td>{{ $r->preparedBy?->name }}</td><td>{{ $r->approvedBy?->name }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="muted">Not approved yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <div class="toolbar" style="justify-content:space-between;margin-bottom:6px">
                    <h3 style="font-size:13px">Reference document revision control</h3>
                    @if ($editable)<button type="button" class="btn btn-outline btn-sm" wire:click="addRow('documents')"><i class="fa-solid fa-plus"></i> Add document</button>@endif
                </div>
                <div class="table-wrap">
                    <table class="list">
                        <thead><tr><th>Document</th><th>Originator</th><th>Doc ref no *</th><th>Issue *</th><th>Issue date</th><th>Customer level</th><th>Active</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($rows['documents'] ?? [] as $i => $d)
                            <tr wire:key="doc-{{ $i }}">
                                <td><select class="form-control" wire:model="rows.documents.{{ $i }}.doc_desc_id"><option value="">—</option>@foreach ($l['doc_desc'] as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></td>
                                <td><select class="form-control" wire:model="rows.documents.{{ $i }}.originator_id"><option value="">—</option>@foreach ($l['originator'] as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></td>
                                <td><input type="text" class="form-control" wire:model="rows.documents.{{ $i }}.doc_ref_no">@error("rows.documents.$i.doc_ref_no") <span class="error">{{ $message }}</span> @enderror</td>
                                <td><input type="number" min="0" class="form-control" style="width:70px" wire:model="rows.documents.{{ $i }}.issue_no"></td>
                                <td><input type="date" class="form-control" wire:model="rows.documents.{{ $i }}.issue_date"></td>
                                <td><input type="text" class="form-control" style="width:90px" wire:model="rows.documents.{{ $i }}.customer_level"></td>
                                <td style="text-align:center"><input type="checkbox" wire:model="rows.documents.{{ $i }}.active"></td>
                                <td>@if ($editable)<button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('documents', {{ $i }})"><i class="fa-solid fa-trash"></i></button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="muted">No reference documents.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 3. TECHNICAL REQUIREMENT-1 --}}
            <div x-show="tab === 'tech'" class="card-body">
                <div class="toolbar" style="margin-bottom:12px">
                    @foreach (['serials' => '1a Serial numbers', 'design' => '1b Design standards', 'nonstd' => '1c Non-standard', 'dev' => '1d Deviations', 'unstated' => '1e Unstated', 'gad' => '1f GAD', 'csp' => '1f CSP'] as $key => $label)
                        <button type="button" class="btn btn-sm" :class="tech === '{{ $key }}' ? 'btn-edit' : 'btn-outline'" @click="tech = '{{ $key }}'">{{ $label }}</button>
                    @endforeach
                </div>

                {{-- 1a Serial numbers --}}
                <div x-show="tech === 'serials'">
                    @if ($editable) @include($tick, ['code' => '1a']) @endif
                    <div class="toolbar" style="justify-content:space-between;margin-bottom:6px">
                        <h3 style="font-size:13px">Line items (valve qty must total {{ $wo->valve_qty }}, spare qty {{ $wo->spare_qty }})</h3>
                        @if ($editable)
                            <div class="toolbar">
                                <a href="{{ route('sales.croe.template', $wo) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-file-excel"></i> Download Valve_Spec template</a>
                                <input type="file" wire:model="excel" accept=".xlsx,.xls" class="form-control" style="width:220px">
                                <button type="button" class="btn btn-outline btn-sm" wire:click="uploadExcel" @disabled(! $excel)><i class="fa-solid fa-upload"></i> Upload Valve_Spec &amp; generate</button>
                                <button type="button" class="btn btn-outline btn-sm" wire:click="addItem"><i class="fa-solid fa-plus"></i> Add item</button>
                            </div>
                        @endif
                    </div>
                    <div class="table-wrap">
                        <table class="list">
                            <thead><tr><th>Sheet</th><th>Type</th><th>Qty</th><th>Tag no</th><th>Part no</th><th>Description *</th><th>Size</th><th>Rating</th><th>Model</th><th>Body</th><th>Trim</th><th>UOM</th><th>Unit price</th><th>Disc %</th><th>Req. delivery</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($items as $i => $it)
                                <tr wire:key="item-{{ $i }}">
                                    <td><input type="number" class="form-control" style="min-width:60px" wire:model="items.{{ $i }}.item_no">@error("items.$i.item_no") <span class="error">{{ $message }}</span> @enderror</td>
                                    <td><select class="form-control" style="min-width:90px" wire:model="items.{{ $i }}.kind"><option value="valve">Valve</option><option value="spare">Spare</option><option value="service">Service</option></select></td>
                                    <td><input type="number" step="0.01" class="form-control" style="min-width:60px" wire:model="items.{{ $i }}.quantity">@error("items.$i.quantity") <span class="error">{{ $message }}</span> @enderror</td>
                                    @foreach (['tag_no' => 140, 'part_no' => 110, 'description' => 300, 'valve_size' => 60, 'rating' => 100, 'model' => 80, 'body_material' => 180, 'trim_material' => 240] as $f => $w)
                                        <td><input type="text" class="form-control" style="min-width:{{ $w }}px" wire:model="items.{{ $i }}.{{ $f }}">@error("items.$i.$f") <span class="error">{{ $message }}</span> @enderror</td>
                                    @endforeach
                                    <td><select class="form-control" wire:model="items.{{ $i }}.uom">@foreach ($uoms as $u)<option>{{ $u }}</option>@endforeach</select></td>
                                    <td><input type="number" step="0.01" class="form-control" style="min-width:100px" wire:model="items.{{ $i }}.unit_price"></td>
                                    <td><input type="number" step="0.01" class="form-control" style="min-width:60px" wire:model="items.{{ $i }}.discount_pct"></td>
                                    <td><input type="date" class="form-control" wire:model="items.{{ $i }}.requested_delivery_date"></td>
                                    <td>@if ($editable)<button type="button" class="btn btn-sm btn-danger" wire:click="removeItem({{ $i }})"><i class="fa-solid fa-trash"></i></button>@endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="16" class="muted" style="text-align:center;padding:20px">No line items yet. Upload the Valve_Spec sheet (sheet BOM, headers in row 7, data from row 8) or add items by hand.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($editable && $items !== [])
                        <div class="form-actions" style="margin-top:10px"><button type="button" class="btn btn-accent" wire:click="generateSerials"><i class="fa-solid fa-barcode"></i> Generate / update serial numbers</button></div>
                    @endif

                    <h3 style="font-size:13px;margin:14px 0 6px">Serial numbers ({{ $wo->lines->count() }})</h3>
                    <div class="table-wrap">
                        <table class="list">
                            <thead><tr><th>Serial no</th><th>Type</th><th>Tag / part no</th><th>Description</th><th>Size / class / model</th><th>Body / trim</th><th class="num">Qty</th><th>Spec rev</th><th>CR issue</th><th>Spec</th></tr></thead>
                            <tbody>
                            @forelse ($wo->lines as $line)
                                <tr wire:key="serial-{{ $line->id }}" x-data="{ open: false }">
                                    <td class="strong" style="white-space:nowrap">{{ $line->serial_no }}</td><td>{{ ucfirst($line->kind) }}</td><td>{{ $line->tag_no ?? $line->part_no }}</td>
                                    <td>{{ $line->description }}</td><td>{{ trim($line->valve_size.' / '.$line->rating.' / '.$line->model, ' /') }}</td>
                                    <td><small>{{ $line->body_material }}@if ($line->trim_material)<br>{{ $line->trim_material }}@endif</small></td>
                                    <td class="num">{{ $line->quantity }} {{ $line->uom }}</td><td>{{ $line->spec_rev ?? '—' }}</td>
                                    <td>{{ $line->rel_cr_issue ? 'Issue '.$line->rel_cr_issue : 'New' }}</td>
                                    <td style="position:relative">
                                        @if ($line->spec)
                                            <button type="button" class="btn btn-sm btn-outline" @click="open = !open"><i class="fa-solid fa-list"></i> {{ count($line->spec) }}</button>
                                            <div x-show="open" x-cloak style="position:absolute;right:0;top:100%;z-index:50;background:#fff;border:1px solid var(--border);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);padding:10px;max-height:340px;overflow:auto;width:460px">
                                                <strong>{{ $line->serial_no }} - valve specification</strong>
                                                <table class="list" style="margin-top:6px">
                                                    @foreach ($line->spec as $k => $v)<tr><td class="muted" style="width:45%">{{ $k }}</td><td>{{ $v }}</td></tr>@endforeach
                                                </table>
                                            </div>
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="muted">Not generated yet.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- 1b Design standards --}}
                <div x-show="tech === 'design'">
                    @if ($editable) @include($tick, ['code' => '1b']) @endif
                    <table class="list">
                        <thead><tr><th>Valve style *</th><th>Design standard</th><th>End connection std</th><th>Face-to-face std</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($rows['designStds'] ?? [] as $i => $r)
                            <tr wire:key="ds-{{ $i }}">
                                @foreach (['valve_style_id' => 'valve_style', 'design_std_id' => 'design_std', 'end_con_std_id' => 'end_con_std', 'f2f_std_id' => 'f2f_std'] as $f => $list)
                                    <td><select class="form-control" wire:model="rows.designStds.{{ $i }}.{{ $f }}"><option value="">—</option>@foreach ($l[$list] as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@error("rows.designStds.$i.$f") <span class="error">{{ $message }}</span> @enderror</td>
                                @endforeach
                                <td>@if ($editable)<button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('designStds', {{ $i }})"><i class="fa-solid fa-trash"></i></button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="muted">No design standard modifications.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    @if ($editable)<button type="button" class="btn btn-outline btn-sm" style="margin-top:8px" wire:click="addRow('designStds')"><i class="fa-solid fa-plus"></i> Add row</button>@endif
                </div>

                {{-- 1c / 1d / 1e requirement lists --}}
                @foreach (['nonstd' => ['1c', 'non_standard', 'Non-standard requirements'], 'dev' => ['1d', 'deviation', 'Deviations'], 'unstated' => ['1e', 'unstated', 'Unstated requirements']] as $key => [$code, $type, $title])
                    <div x-show="tech === '{{ $key }}'">
                        @if ($editable) @include($tick, ['code' => $code]) @endif
                        <table class="list">
                            <thead><tr><th style="width:24%">Category</th><th>{{ $title }} *</th><th></th></tr></thead>
                            <tbody>
                            @php
                                $count = 0;
                            @endphp
                            @foreach ($rows['requirements'] ?? [] as $i => $r)
                                @if ($r['type'] === $type)
                                    @php
                                        $count++;
                                    @endphp
                                    <tr wire:key="req-{{ $i }}">
                                        <td><select class="form-control" wire:model="rows.requirements.{{ $i }}.category_id"><option value="">—</option>@foreach ($l['dev_category'] as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></td>
                                        <td><input type="text" class="form-control" maxlength="255" wire:model="rows.requirements.{{ $i }}.description">@error("rows.requirements.$i.description") <span class="error">{{ $message }}</span> @enderror</td>
                                        <td>@if ($editable)<button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('requirements', {{ $i }})"><i class="fa-solid fa-trash"></i></button>@endif</td>
                                    </tr>
                                @endif
                            @endforeach
                            @if ($count === 0)<tr><td colspan="3" class="muted">None.</td></tr>@endif
                            </tbody>
                        </table>
                        @if ($editable)<button type="button" class="btn btn-outline btn-sm" style="margin-top:8px" wire:click="addRow('requirements', '{{ $type }}')"><i class="fa-solid fa-plus"></i> Add</button>@endif
                    </div>
                @endforeach

                {{-- 1f GAD --}}
                <div x-show="tech === 'gad'">
                    @if ($editable) @include($tick, ['code' => '1f']) @endif
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">GAD template *</label>
                            <select class="form-control" wire:model="form.gad_template"><option value="">—</option><option value="fcc">FCC template</option><option value="customer">Customer template</option></select>
                            @error('form.gad_template') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        @include($sel, ['model' => 'form.gad_views_id', 'label' => 'GAD views', 'options' => $l['views'], 'required' => true])
                    </div>
                </div>

                {{-- 1f CSP --}}
                <div x-show="tech === 'csp'">
                    <p class="muted" style="margin-bottom:8px">Customer supplied parts per serial number (section 1f).</p>
                    <table class="list">
                        <thead><tr><th>Serial no *</th><th>Part no *</th><th>Qty *</th><th>Estimated cost *</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($rows['csp'] ?? [] as $i => $r)
                            <tr wire:key="csp-{{ $i }}">
                                <td><select class="form-control" wire:model="rows.csp.{{ $i }}.work_order_line_id"><option value="">—</option>@foreach ($wo->lines as $line)<option value="{{ $line->id }}">{{ $line->serial_no }}</option>@endforeach</select>@error("rows.csp.$i.work_order_line_id") <span class="error">{{ $message }}</span> @enderror</td>
                                <td><input type="text" class="form-control" wire:model="rows.csp.{{ $i }}.part_no">@error("rows.csp.$i.part_no") <span class="error">{{ $message }}</span> @enderror</td>
                                <td><input type="number" step="0.01" class="form-control" wire:model="rows.csp.{{ $i }}.quantity"></td>
                                <td><input type="number" step="0.01" class="form-control" wire:model="rows.csp.{{ $i }}.estimated_cost"></td>
                                <td>@if ($editable)<button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('csp', {{ $i }})"><i class="fa-solid fa-trash"></i></button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="muted">No customer supplied parts.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    @if ($editable && $wo->lines->isNotEmpty())<button type="button" class="btn btn-outline btn-sm" style="margin-top:8px" wire:click="addRow('csp')"><i class="fa-solid fa-plus"></i> Add part</button>@endif
                </div>
            </div>

            {{-- 4. LEGAL --}}
            <div x-show="tab === 'legal'" class="card-body">
                @if ($editable) @include($tick, ['code' => '2a']) @endif
                <h3 style="font-size:13px;margin-bottom:6px">Legal requirements *</h3>
                <div class="perm-grid" style="grid-template-columns:repeat(auto-fill,minmax(140px,1fr));margin-bottom:12px">
                    @foreach ($legalFlagList as $key => $label)
                        <label class="form-check"><input type="checkbox" wire:model="legalFlags" value="{{ $key }}"> <span>{{ $label }}</span></label>
                    @endforeach
                </div>
                <table class="list">
                    <thead><tr><th>Clause</th><th>Requirement / document *</th><th>Document ref.</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows['legalItems'] ?? [] as $i => $r)
                        <tr wire:key="legal-{{ $i }}">
                            <td><input type="text" class="form-control" wire:model="rows.legalItems.{{ $i }}.clause"></td>
                            <td><input type="text" class="form-control" maxlength="255" wire:model="rows.legalItems.{{ $i }}.requirement">@error("rows.legalItems.$i.requirement") <span class="error">{{ $message }}</span> @enderror</td>
                            <td><input type="text" class="form-control" wire:model="rows.legalItems.{{ $i }}.document_ref"></td>
                            <td>@if ($editable)<button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('legalItems', {{ $i }})"><i class="fa-solid fa-trash"></i></button>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted">At least one legal requirement or document is needed before completion.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @if ($editable)<button type="button" class="btn btn-outline btn-sm" style="margin-top:8px" wire:click="addRow('legalItems')"><i class="fa-solid fa-plus"></i> Add legal requirement</button>@endif
                <div style="margin-top:14px">
                    @if ($editable) @include($tick, ['code' => '2b']) @endif
                    <div class="form-grid">
                        @include($sel, ['model' => 'form.legalisation_id', 'label' => 'Legalisation', 'options' => $l['legalisation']])
                        <div class="form-group wide">
                            <label class="form-label">Legal notes</label>
                            <textarea class="form-control" rows="2" wire:model="form.legal_notes"></textarea>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 5. CDD --}}
            <div x-show="tab === 'cdd'" class="card-body" x-data="{ all: '' }">
                @if ($editable) @include($tick, ['code' => '3a']) @endif
                @if ($editable && $wo->lines->isNotEmpty())
                    <div class="toolbar" style="margin-bottom:10px">
                        <span class="muted">Same CDD for all serial numbers:</span>
                        <input type="date" class="form-control" style="width:170px" x-model="all">
                        <button type="button" class="btn btn-outline btn-sm" @click="$wire.applyCddToAll(all)" :disabled="!all">Apply</button>
                    </div>
                @endif
                <div class="table-wrap">
                    <table class="list">
                        <thead><tr><th>Serial no</th><th>Description</th><th>Customer requested</th><th>CDD (contractual) *</th><th>Ex-works plan</th><th>Acknowledged delivery</th></tr></thead>
                        <tbody>
                        @forelse ($lines as $id => $ln)
                            <tr wire:key="cdd-{{ $id }}">
                                <td class="strong" style="white-space:nowrap">{{ $lineModels[$id]->serial_no ?? '' }}</td>
                                <td>{{ $lineModels[$id]->description ?? '' }}</td>
                                <td>{{ $lineModels[$id]?->requested_delivery_date?->format('d-m-Y') ?? '—' }}</td>
                                <td><input type="date" class="form-control" wire:model="lines.{{ $id }}.cdd" @style(['border-color:#f59e0b' => blank($ln['cdd'])])></td>
                                <td><input type="date" class="form-control" wire:model="lines.{{ $id }}.exworks_date"></td>
                                <td><input type="date" class="form-control" wire:model="lines.{{ $id }}.ack_delivery_date"></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="muted">Generate the serial numbers first.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="muted" style="margin-top:8px"><i class="fa-solid fa-circle-info"></i> The manufacturing plan from Planning will show here once the Planning module is on the web.</p>
            </div>

            {{-- 6. COMMERCIAL & SHIPPING --}}
            <div x-show="tab === 'commercial'" class="card-body">
                <div class="toolbar" style="margin-bottom:12px">
                    @foreach (['ld' => '4a Commercial terms - LD', 'payment' => '4aCT Payment mode', 'shipping' => '4b / 4bST Shipping terms', 'pricing' => 'Pricing', 'communication' => 'BIS Communication'] as $key => $label)
                        <button type="button" class="btn btn-sm" :class="comm === '{{ $key }}' ? 'btn-edit' : 'btn-outline'" @click="comm = '{{ $key }}'">{{ $label }}</button>
                    @endforeach
                </div>

                <div x-show="comm === 'ld'">
                    @if ($editable) @include($tick, ['code' => '4a']) @endif
                    <h3 style="font-size:13px;margin-bottom:6px">Liquidated damages (%)</h3>
                    <div class="form-grid">
                        @foreach (['ld_supply_limit' => 'Supply - limit', 'ld_supply_undelivered' => 'Supply - undelivered portion', 'ld_supply_full_order' => 'Supply - full order',
                                   'ld_doc_limit' => 'Documents - limit', 'ld_doc_undelivered' => 'Documents - undelivered portion', 'ld_doc_full_order' => 'Documents - full order'] as $f => $label)
                            <div class="form-group">
                                <label class="form-label">{{ $label }}</label>
                                <input type="number" step="0.01" min="0" max="100" class="form-control" wire:model="form.{{ $f }}">
                                @error('form.'.$f) <span class="error">{{ $message }}</span> @enderror
                            </div>
                        @endforeach
                        <div class="form-group wide">
                            <label class="form-label">Commercial notes</label>
                            <textarea class="form-control" rows="3" wire:model="form.commercial_notes"></textarea>
                        </div>
                    </div>
                    <div class="toolbar" style="justify-content:space-between;margin:6px 0">
                        <h3 style="font-size:13px">Other charges</h3>
                        @if ($editable && count($rows['charges'] ?? []) < 3)<button type="button" class="btn btn-outline btn-sm" wire:click="addRow('charges')"><i class="fa-solid fa-plus"></i> Add charge</button>@endif
                    </div>
                    <table class="list">
                        <thead><tr><th>Charge *</th><th>Description</th><th>Value *</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($rows['charges'] ?? [] as $i => $r)
                            <tr wire:key="chg-{{ $i }}">
                                <td><select class="form-control" wire:model="rows.charges.{{ $i }}.charge_id"><option value="">—</option>@foreach ($l['charges'] as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@error("rows.charges.$i.charge_id") <span class="error">{{ $message }}</span> @enderror</td>
                                <td><input type="text" class="form-control" wire:model="rows.charges.{{ $i }}.description"></td>
                                <td><input type="number" step="0.01" class="form-control" wire:model="rows.charges.{{ $i }}.value"></td>
                                <td>@if ($editable)<button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('charges', {{ $i }})"><i class="fa-solid fa-trash"></i></button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="muted">None.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

                <div x-show="comm === 'payment'">
                    @if ($editable) @include($tick, ['code' => '4aCT']) @endif
                    <div class="form-grid">
                        @include($sel, ['model' => 'form.payment_terms_id', 'label' => 'Payment terms', 'options' => $l['payment_terms'], 'required' => true])
                        @include($sel, ['model' => 'form.credit_terms_id', 'label' => 'Credit terms', 'options' => $l['applicable']])
                        @include($sel, ['model' => 'form.payment_risk_id', 'label' => 'Payment risk', 'options' => $l['payment_risk']])
                        @include($sel, ['model' => 'form.credit_block_id', 'label' => 'Credit block', 'options' => $l['credit_block']])
                        @include($sel, ['model' => 'form.retention_payment_id', 'label' => 'Retention payment', 'options' => $l['retention']])
                        @include($sel, ['model' => 'form.warranty_id', 'label' => 'Warranty period', 'options' => $l['warranty']])
                        @foreach (['advance_bg' => 'Advance bank guarantee', 'performance_bg' => 'Performance bank guarantee', 'cpbg' => 'CPBG'] as $f => $label)
                            @include($sel, ['model' => "form.{$f}_id", 'label' => $label, 'options' => $l['app_specify']])
                            <div class="form-group">
                                <label class="form-label">{{ $label }} expiry</label>
                                <input type="date" class="form-control" wire:model="form.{{ $f }}_expiry">
                            </div>
                        @endforeach
                    </div>
                    <div class="toolbar" style="justify-content:space-between;margin:6px 0">
                        <h3 style="font-size:13px">Milestone payments (total {{ $milestoneTotal }}%)</h3>
                        @if ($editable)<button type="button" class="btn btn-outline btn-sm" wire:click="addRow('milestones')"><i class="fa-solid fa-plus"></i> Add milestone</button>@endif
                    </div>
                    <div class="table-wrap">
                        <table class="list">
                            <thead><tr><th>Milestone *</th><th>Credit term</th><th>% *</th><th>Expected proforma</th><th>Expected collection</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($rows['milestones'] ?? [] as $i => $r)
                                <tr wire:key="ms-{{ $i }}">
                                    <td><select class="form-control" wire:model="rows.milestones.{{ $i }}.milestone_id"><option value="">—</option>@foreach ($l['milestone'] as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@error("rows.milestones.$i.milestone_id") <span class="error">{{ $message }}</span> @enderror</td>
                                    <td><select class="form-control" wire:model="rows.milestones.{{ $i }}.credit_term_id"><option value="">—</option>@foreach ($l['credit_term'] as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></td>
                                    <td><input type="number" step="0.001" class="form-control" style="width:90px" wire:model.live.debounce.500ms="rows.milestones.{{ $i }}.percent">@error("rows.milestones.$i.percent") <span class="error">{{ $message }}</span> @enderror</td>
                                    <td><input type="date" class="form-control" wire:model="rows.milestones.{{ $i }}.expected_proforma_date"></td>
                                    <td><input type="date" class="form-control" wire:model="rows.milestones.{{ $i }}.expected_collection_date"></td>
                                    <td>@if ($editable)<button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('milestones', {{ $i }})"><i class="fa-solid fa-trash"></i></button>@endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="muted">No milestones.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div x-show="comm === 'shipping'">
                    @if ($editable) @include($tick, ['code' => '4bST']) @endif
                    <div class="form-grid">
                        @include($sel, ['model' => 'form.price_basis_id', 'label' => 'Price basis', 'options' => $l['price_basis'], 'required' => true])
                        <div class="form-group"><label class="form-label">Price basis location</label><input type="text" class="form-control" wire:model="form.price_basis_location"></div>
                        @include($sel, ['model' => 'form.delivery_terms_id', 'label' => 'Delivery terms (Incoterm)', 'options' => $l['price_basis'], 'required' => true])
                        <div class="form-group"><label class="form-label">Delivery terms location</label><input type="text" class="form-control" wire:model="form.delivery_terms_location"></div>
                        @include($sel, ['model' => 'form.packing_forwarding_id', 'label' => 'Packing & forwarding', 'options' => $l['misc']])
                        <div class="form-group"><label class="form-label">Packing & forwarding value</label><input type="number" step="0.01" class="form-control" wire:model="form.packing_forwarding_value"></div>
                        @include($sel, ['model' => 'form.freight_id', 'label' => 'Freight', 'options' => $l['misc']])
                        <div class="form-group"><label class="form-label">Freight value</label><input type="number" step="0.01" class="form-control" wire:model="form.freight_value"></div>
                        @include($sel, ['model' => 'form.insurance_id', 'label' => 'Insurance', 'options' => $l['misc']])
                    </div>
                    <div style="margin-top:10px">@if ($editable) @include($tick, ['code' => '4b']) @endif</div>
                    <div class="form-grid">
                        @foreach (['freight_forwarder' => 'Freight forwarder', 'final_destination' => 'Final destination', 'port_of_discharge' => 'Port of discharge'] as $f => $label)
                            <div class="form-group"><label class="form-label">{{ $label }}</label><input type="text" class="form-control" wire:model="form.{{ $f }}">@error('form.'.$f) <span class="error">{{ $message }}</span> @enderror</div>
                        @endforeach
                        <div class="form-group"><label class="form-label">No. of shipments</label><input type="number" min="1" class="form-control" wire:model="form.no_of_shipments"></div>
                        @include($sel, ['model' => 'form.packing_preservation_id', 'label' => 'Packing & preservation', 'options' => $l['packing'], 'required' => true])
                        @foreach (['partial_shipment_id' => 'Partial shipment', 'shipping_invoice_id' => 'Shipping invoice', 'cert_of_origin_id' => 'Certificate of origin',
                                   'collection_note_id' => 'Collection note', 'delivery_note_pod_id' => 'Delivery note / POD', 'fumigation_id' => 'Fumigation',
                                   'made_in_india_id' => 'Made in India marking', 'commissioning_spares_id' => 'Commissioning spares', 'installation_supervision_id' => 'Installation supervision'] as $f => $label)
                            @include($sel, ['model' => "form.{$f}", 'label' => $label, 'options' => $l['applicable']])
                        @endforeach
                        @include($sel, ['model' => 'form.site_location_id', 'label' => 'Site location (country)', 'options' => $l['country']])
                        @include($sel, ['model' => 'form.notify_party_id', 'label' => 'Notify party', 'options' => $customers])
                        @include($sel, ['model' => 'form.agent_id', 'label' => 'Agent', 'options' => $customers])
                        <div class="form-group wide"><label class="form-label">Shipping notes</label><textarea class="form-control" rows="3" wire:model="form.shipping_notes"></textarea></div>
                    </div>
                </div>

                <div x-show="comm === 'pricing'">
                    @php
                        $priceTotal = '0';
                    @endphp
                    <div class="toolbar" style="justify-content:space-between;margin-bottom:8px">
                        <span class="muted">Price verification: one row per serial number. Currency {{ $currencyCode }}, exchange factor {{ $wo->exchange_factor }} (from the order acknowledgement).</span>
                        @if ($editable && $wo->lines->isNotEmpty())
                            <div class="toolbar">
                                <a href="{{ route('sales.croe.price-template', $wo) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-file-excel"></i> Download Price verification sheet</a>
                                <input type="file" wire:model="priceExcel" accept=".xlsx,.xls,.xlsm" class="form-control" style="width:220px">
                                <button type="button" class="btn btn-outline btn-sm" wire:click="uploadPrices" @disabled(! $priceExcel)><i class="fa-solid fa-upload"></i> Upload price sheet</button>
                            </div>
                        @endif
                    </div>
                    @error('priceExcel') <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div> @enderror
                    @if ($errors->has('price'))
                        <div class="alert alert-danger" style="display:block"><ul style="margin-left:18px">@foreach ($errors->get('price') as $m)<li>{{ $m }}</li>@endforeach</ul></div>
                    @endif
                    <div class="table-wrap">
                        <table class="list">
                            <thead>
                            <tr>
                                <th>Serial no</th><th>PO item no</th><th>Ship to</th><th>Mode of shipment</th><th>Valve with spares</th>
                                <th>LP total</th><th>LP factor %</th><th>Discount LP %</th><th>Mark-up cost B/O</th><th>Mark-up % B/O</th>
                                <th>Mark-up cost manuf</th><th>Mark-up % manuf</th><th class="num">Cost of sales</th><th>Agency comm. %</th>
                                <th class="num">Unit price w/o agency comm</th><th>Unit price ex-works unpacked</th><th class="num">Exp. gross margin %</th>
                                <th>PO unit price</th><th>Disc %</th><th class="num">PO qty</th><th class="num">PO total price</th><th>Product category</th><th>CSP</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse ($lines as $id => $ln)
                                @php
                                    $qty = (string) ($lineModels[$id]->quantity ?? 1);
                                    $value = \Modules\Sales\Support\Money::lineValue($qty, (string) ($ln['unit_price'] ?: 0), (string) ($ln['discount_pct'] ?: 0));
                                    $priceTotal = \Modules\Sales\Support\Money::sum([$priceTotal, $value]);
                                    $calc = \Modules\Sales\Services\PriceSheetService::derived($ln, (string) $wo->exchange_factor);
                                @endphp
                                <tr wire:key="price-{{ $id }}">
                                    <td class="strong" style="white-space:nowrap">{{ $lineModels[$id]->serial_no ?? '' }}</td>
                                    <td><input type="text" class="form-control" style="min-width:60px" wire:model="lines.{{ $id }}.po_sl_no"></td>
                                    <td><select class="form-control" style="min-width:60px" wire:model="lines.{{ $id }}.ship_to_code"><option value="">—</option>@foreach (['A', 'B', 'C', 'D'] as $c)<option>{{ $c }}</option>@endforeach</select>@error("lines.$id.ship_to_code") <span class="error">{{ $message }}</span> @enderror</td>
                                    <td><input type="text" class="form-control" style="min-width:80px" wire:model="lines.{{ $id }}.despatch_mode"></td>
                                    <td style="text-align:center"><input type="checkbox" wire:model="lines.{{ $id }}.valve_with_spares"></td>
                                    @foreach (['lp_total' => 100, 'lp_factor' => 70, 'discount_from_lp' => 70, 'markup_cost_bo' => 90, 'markup_bo_pct' => 70, 'markup_cost_mfg' => 90, 'markup_mfg_pct' => 70] as $f => $w)
                                        <td><input type="number" step="0.01" class="form-control" style="min-width:{{ $w }}px" wire:model.live.debounce.600ms="lines.{{ $id }}.{{ $f }}">@error("lines.$id.$f") <span class="error">{{ $message }}</span> @enderror</td>
                                    @endforeach
                                    <td class="num">{{ $calc['cost_of_sales'] !== null ? $money($calc['cost_of_sales']) : '—' }}</td>
                                    <td><input type="number" step="0.01" class="form-control" style="min-width:70px" wire:model.live.debounce.600ms="lines.{{ $id }}.agency_commission_pct">@error("lines.$id.agency_commission_pct") <span class="error">{{ $message }}</span> @enderror</td>
                                    <td class="num">{{ $calc['unit_price_no_agency'] !== null ? $money($calc['unit_price_no_agency']) : '—' }}</td>
                                    <td><input type="number" step="0.01" class="form-control" style="min-width:100px" wire:model="lines.{{ $id }}.exworks_unpacked"></td>
                                    <td class="num" @style(['color:#b91c1c' => $calc['gross_margin'] !== null && (float) $calc['gross_margin'] < 0])>{{ $calc['gross_margin'] ?? '—' }}</td>
                                    <td><input type="number" step="0.01" class="form-control" style="min-width:100px" wire:model.live.debounce.600ms="lines.{{ $id }}.unit_price">@error("lines.$id.unit_price") <span class="error">{{ $message }}</span> @enderror</td>
                                    <td><input type="number" step="0.01" class="form-control" style="min-width:60px" wire:model.live.debounce.600ms="lines.{{ $id }}.discount_pct"></td>
                                    <td class="num">{{ rtrim(rtrim($qty, '0'), '.') }}</td>
                                    <td class="num">{{ $money($value) }}</td>
                                    <td><select class="form-control" style="min-width:110px" wire:model="lines.{{ $id }}.product_category_id"><option value="">—</option>@foreach ($l['product_category'] as $pid => $n)<option value="{{ $pid }}">{{ $n }}</option>@endforeach</select></td>
                                    <td style="text-align:center"><input type="checkbox" wire:model="lines.{{ $id }}.csp"></td>
                                </tr>
                            @empty
                                <tr><td colspan="23" class="muted">Generate the serial numbers first.</td></tr>
                            @endforelse
                            </tbody>
                            @if ($lines !== [])
                                <tfoot><tr><td colspan="20" class="strong">PO total ({{ $currencyCode }}) &middot; OA value {{ $money($wo->total_value) }}</td>
                                    <td class="num strong" @style(['color:#b91c1c' => bccomp($priceTotal, (string) $wo->total_value, 2) !== 0])>{{ $money($priceTotal) }}</td><td colspan="2"></td></tr></tfoot>
                            @endif
                        </table>
                    </div>
                    <p class="muted" style="margin-top:8px"><i class="fa-solid fa-circle-info"></i>
                        Cost of sales = LP total &times; LP factor + mark-up costs. Unit price w/o agency comm = (1 &minus; agency %) &times; exchange factor &times; PO unit price.
                        Exp. gross margin = (1 &minus; cost of sales &divide; unit price w/o agency comm) &times; 100. PO total shown in red when it differs from the OA value.</p>
                </div>

                <div x-show="comm === 'communication'">
                    @if ($editable) @include($tick, ['code' => 'BIS']) @endif
                    <div class="form-grid">
                        @include($sel, ['model' => 'form.bill_to_id', 'label' => 'Bill to', 'options' => $customers, 'required' => true])
                        <div class="form-group"><label class="form-label">Bill to - kind attention</label><input type="text" class="form-control" wire:model="form.bill_to_attention"></div>
                        @include($sel, ['model' => 'form.sold_to_id', 'label' => 'Sold to', 'options' => $customers, 'required' => true])
                        <div class="form-group"><label class="form-label">Sold to - kind attention</label><input type="text" class="form-control" wire:model="form.sold_to_attention"></div>
                    </div>
                    <div class="toolbar" style="justify-content:space-between;margin:6px 0">
                        <h3 style="font-size:13px">Ship to addresses (A-D) *</h3>
                        @if ($editable && count($rows['shipTo'] ?? []) < 4)<button type="button" class="btn btn-outline btn-sm" wire:click="addRow('shipTo')"><i class="fa-solid fa-plus"></i> Add ship-to</button>@endif
                    </div>
                    <table class="list">
                        <thead><tr><th>Code</th><th>Customer</th><th>Or address</th><th>Kind attention</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($rows['shipTo'] ?? [] as $i => $r)
                            <tr wire:key="ship-{{ $i }}">
                                <td class="strong">{{ $r['code'] }}@error("rows.shipTo.$i.code") <span class="error">{{ $message }}</span> @enderror</td>
                                <td><select class="form-control" wire:model="rows.shipTo.{{ $i }}.customer_id"><option value="">—</option>@foreach ($customers as $cid => $n)<option value="{{ $cid }}">{{ $n }}</option>@endforeach</select></td>
                                <td><textarea class="form-control" rows="2" wire:model="rows.shipTo.{{ $i }}.address"></textarea></td>
                                <td><input type="text" class="form-control" wire:model="rows.shipTo.{{ $i }}.attention"></td>
                                <td>@if ($editable)<button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('shipTo', {{ $i }})"><i class="fa-solid fa-trash"></i></button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="muted">No ship-to address.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            </fieldset>
        </div>

        {{-- Workflow panels --}}
        <div class="dash-bottom-grid">
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-list-check"></i>Status</h2></div>
                <div class="card-body">
                    @if ($problems !== [])
                        <p style="margin-bottom:6px"><strong>Still needed before completion / approval:</strong></p>
                        <ul style="margin-left:18px">
                            @foreach ($problems as $code => $messages)
                                @foreach ($messages as $m)<li><strong>{{ $code }}</strong> {{ $sections[$code] }}: {{ $m }}</li>@endforeach
                            @endforeach
                        </ul>
                    @elseif ($cr->stage !== 'approved')
                        <p class="muted"><i class="fa-solid fa-circle-check" style="color:#16a34a"></i> All sections are complete.</p>
                    @else
                        <p class="muted">Approved{{ $cr->approvedBy ? ' by '.$cr->approvedBy->name : '' }} on {{ $cr->approved_at?->format('d-m-Y H:i') }} (issue {{ $cr->issue_no }}).</p>
                    @endif
                    @if ($cr->stage === 'completed')
                        <p class="muted" style="margin-top:8px">Completed by {{ $cr->completedBy?->name }} on {{ $cr->completed_at?->format('d-m-Y H:i') }}: "{{ $cr->completion_remarks }}". Approval due {{ $cr->approvalDue()?->format('d-m-Y') }}.</p>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-paper-plane"></i>Actions</h2></div>
                <div class="card-body">
                    @if (\Modules\Sales\Services\ContractReviewDocuments::available($cr))
                        <div class="toolbar" style="margin-bottom:12px">
                            <button type="button" class="btn btn-primary" x-data @click="$dispatch('cr-download', { url: '{{ route('sales.croe.documents', $wo) }}', wo: '{{ $wo->wo_no }}' })"><i class="fa-solid fa-download"></i> Download reports</button>
                        </div>
                    @endif
                    @if ($cr->isEditable() && ! $readOnly)
                        <div class="toolbar" style="margin-bottom:12px">
                            <button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save as draft</button>
                            <span class="muted">Checks only the sections ticked "modified".</span>
                        </div>
                        @if ($cr->stage === 'draft')
                            <div class="form-group">
                                <label class="form-label">Description of change for issue {{ $cr->nextIssueNo() }} *</label>
                                <input type="text" class="form-control" maxlength="255" wire:model="completeNote">
                                @error('completeNote') <span class="error">{{ $message }}</span> @enderror
                            </div>
                            <button type="button" class="btn btn-accent" wire:click="complete" wire:confirm="Mark the contract review complete and send it for approval?"><i class="fa-solid fa-check-double"></i> CR complete</button>
                        @endif
                    @elseif ($cr->stage === 'completed')
                        @can('sales.croe.approve')
                            <div class="toolbar" style="margin-bottom:12px">
                                <button type="button" class="btn btn-accent" wire:click="approve" wire:confirm="Approve and release issue {{ $cr->nextIssueNo() }}? Engineering will be informed."><i class="fa-solid fa-stamp"></i> Approve &amp; release</button>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Reason for rework</label>
                                <input type="text" class="form-control" maxlength="255" wire:model="reworkReason">
                                @error('reworkReason') <span class="error">{{ $message }}</span> @enderror
                            </div>
                            <button type="button" class="btn btn-danger" wire:click="returnForRework"><i class="fa-solid fa-rotate-left"></i> Return for rework</button>
                        @else
                            <p class="muted">Waiting for approval.</p>
                        @endcan
                    @elseif ($cr->stage === 'approved')
                        @can('sales.croe.update')
                            <button type="button" class="btn btn-outline" wire:click="amend" wire:confirm="Start an amendment of issue {{ $cr->issue_no }}?"><i class="fa-solid fa-code-branch"></i> Amend</button>
                        @else
                            <p class="muted">Approved.</p>
                        @endcan
                    @else
                        <p class="muted">View mode.</p>
                    @endif
                </div>
            </div>
        </div>
    @endif
    @include('sales::livewire.partials.cr-download')
</div>

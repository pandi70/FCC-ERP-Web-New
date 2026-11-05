@php
    $statuses = \Modules\Purchase\Livewire\Evaluations::STATUSES;
    $badge = [0 => 'badge-yellow', 1 => 'badge-green', 2 => 'badge-red'];
    $canPurchase = Gate::allows('purchase.evaluation.purchase');
    $canQuality = Gate::allows('purchase.evaluation.quality');
    $methodNames = $methods->pluck('description', 'code');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif

    @if ($editing)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clipboard-check"></i>{{ $editingId ? 'Supplier evaluation '.DB::table('pur_evaluations')->where('id', $editingId)->value('number') : 'New supplier evaluation' }}</h2></div>
            <div class="card-body">
                <h3 style="font-size:13px;margin-bottom:8px">Purchase section</h3>
                <div class="fgrid">
                    <div class="form-group" style="grid-column:span 2"><label>Supplier *</label>
                        <select class="form-control" wire:model="form.supplier_id" @disabled(! $canPurchase || $editingId)><option value="">—</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                        @error('form.supplier_id')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Assessment type *</label>
                        <select class="form-control" wire:model.live="form.assessment_type" @disabled(! $canPurchase)>@foreach ($types as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select>
                        @error('form.assessment_type')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Assessment requested date *</label><input type="date" class="form-control" wire:model="form.request_date" @disabled(! $canPurchase)></div>
                    <div class="form-group" style="grid-column:span 2"><label>Method of assessment requested *</label>
                        <select class="form-control" wire:model="form.method_requested" @disabled(! $canPurchase)><option value="">—</option>
                            @foreach ($methods->where('assessment_type', (int) $form['assessment_type']) as $m)<option value="{{ $m->code }}">{{ $m->description }}{{ $m->is_active ? '' : ' (inactive)' }}</option>@endforeach</select>
                        @error('form.method_requested')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>PO number</label><input type="text" class="form-control" maxlength="16" wire:model="form.po_no" @disabled(! $canPurchase)>@error('form.po_no')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Agenda</label>
                        <select class="form-control" wire:model="form.agenda" @disabled(! $canPurchase)><option value="">—</option>@foreach ($agendas as $c => $a)<option value="{{ $c }}">{{ $a }}</option>@endforeach</select></div>
                    <div class="form-group"><label>Frequency</label><input type="number" class="form-control" wire:model="form.frequency" @disabled(! $canPurchase)></div>
                    <div class="form-group"><label>Process validation requirements</label>
                        <select class="form-control" wire:model="form.process_validation" @disabled(! $canPurchase)><option value="1">Applicable</option><option value="2">Not applicable</option></select></div>
                    <div class="form-group" style="grid-column:span 2"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="form.remarks" @disabled(! $canPurchase)></div>
                </div>
                <div class="toolbar" style="margin-top:8px">
                    <label class="form-check"><input type="checkbox" wire:model="form.critical" @disabled(! $canPurchase)> <span>Critical supplier</span></label>
                    <label class="form-check"><input type="checkbox" wire:model="form.supply_chain_control" @disabled(! $canPurchase)> <span>Type &amp; extent of control on the supply chain</span></label>
                </div>

                <h3 style="font-size:13px;margin:16px 0 8px">Requested scope (part group / sub group)</h3>
                <table class="list">
                    <thead><tr><th>Part group *</th><th>Part sub group *</th><th>Status (QC)</th><th>GRN no</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($scopes as $i => $s)
                        <tr wire:key="sc-{{ $i }}">
                            <td><select class="form-control" wire:model.live="scopes.{{ $i }}.group_code" @disabled(! $canPurchase)><option value="">—</option>@foreach ($groups as $c => $n)<option value="{{ $c }}">{{ $c }} - {{ $n }}</option>@endforeach</select>@error("scopes.$i.group_code")<span class="error">{{ $message }}</span>@enderror</td>
                            <td><select class="form-control" wire:model="scopes.{{ $i }}.sub_group_code" @disabled(! $canPurchase)><option value="">—</option>@foreach ($subs[$s['group_code']] ?? [] as $c => $n)<option value="{{ $c }}">{{ $c }} - {{ $n }}</option>@endforeach</select>@error("scopes.$i.sub_group_code")<span class="error">{{ $message }}</span>@enderror</td>
                            <td><select class="form-control" wire:model="scopes.{{ $i }}.status" @disabled(! $canQuality)>@foreach ($statuses as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></td>
                            <td><input type="text" class="form-control" maxlength="12" wire:model="scopes.{{ $i }}.grn_no" @disabled(! $canQuality)></td>
                            <td>@if ($canPurchase)<button type="button" class="btn btn-sm btn-outline" wire:click="removeScope({{ $i }})" title="Remove"><i class="fa-solid fa-xmark"></i></button>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @error('scopes')<span class="error">{{ $message }}</span>@enderror
                @if ($canPurchase)<button type="button" class="btn btn-outline btn-sm" style="margin-top:6px" wire:click="addScope"><i class="fa-solid fa-plus"></i> Add scope</button>@endif

                <h3 style="font-size:13px;margin:16px 0 8px">QC section</h3>
                <div class="fgrid">
                    <div class="form-group"><label>Status</label><select class="form-control" wire:model="form.status" @disabled(! $canQuality)>@foreach ($statuses as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
                    <div class="form-group"><label>Status date</label><input type="date" class="form-control" wire:model="form.status_date" @disabled(! $canQuality)></div>
                    <div class="form-group" style="grid-column:span 2"><label>Method of assessment</label>
                        <select class="form-control" wire:model="form.method" @disabled(! $canQuality)><option value="">—</option>@foreach ($methods->where('assessment_type', (int) $form['assessment_type']) as $m)<option value="{{ $m->code }}">{{ $m->description }}</option>@endforeach</select></div>
                    <div class="form-group"><label>Next assessment date</label><input type="date" class="form-control" wire:model="form.next_date" @disabled(! $canQuality)></div>
                </div>
                <table class="list" style="margin-top:8px">
                    <thead><tr><th>Assessment criteria</th><th class="num">Total points</th><th class="num">Min req. points</th><th class="num">Actual points</th><th>GRN no</th><th>Document</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($points as $i => $p)
                        <tr wire:key="pt-{{ $i }}">
                            <td><select class="form-control" wire:model="points.{{ $i }}.criteria" @disabled(! $canQuality)><option value="">—</option>@foreach ($methods as $m)<option value="{{ $m->code }}">{{ $m->description }} ({{ $types[$m->assessment_type] ?? '' }})</option>@endforeach</select>@error("points.$i.criteria")<span class="error">{{ $message }}</span>@enderror</td>
                            @foreach (['total_points', 'min_points', 'actual_points'] as $k)<td><input type="number" class="form-control" style="max-width:90px" wire:model="points.{{ $i }}.{{ $k }}" @disabled(! $canQuality)></td>@endforeach
                            <td><input type="text" class="form-control" maxlength="12" wire:model="points.{{ $i }}.grn_no" @disabled(! $canQuality)></td>
                            <td><input type="checkbox" wire:model="points.{{ $i }}.document_ok" @disabled(! $canQuality)></td>
                            <td>@if ($canQuality)<button type="button" class="btn btn-sm btn-outline" wire:click="removePoint({{ $i }})" title="Remove"><i class="fa-solid fa-xmark"></i></button>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if ($canQuality)<button type="button" class="btn btn-outline btn-sm" style="margin-top:6px" wire:click="addPoint"><i class="fa-solid fa-plus"></i> Add criteria</button>@endif

                <div class="toolbar" style="justify-content:flex-end;margin-top:14px">
                    <button type="button" class="btn btn-outline" wire:click="$set('editing', false)">Cancel</button>
                    @if ($canPurchase || $canQuality)<button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Submit</button>@endif
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-clipboard-check"></i>Supplier evaluations ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Assessment no, supplier"></div>
                <select class="form-control" wire:model.live="filter"><option value="all">All</option><option value="pending">Pending (QC)</option><option value="due">Re-assessment due in 30 days</option></select>
                @if ($canPurchase)<button type="button" class="btn btn-accent btn-sm" wire:click="create"><i class="fa-solid fa-plus"></i> New</button>@endif
            </div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>Assessment no</th><th>Supplier</th><th>Type</th><th>Requested</th><th>Method requested</th><th>Status</th><th>Next assessment</th><th class="num">Actions</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr wire:key="ev-{{ $r->id }}">
                        <td class="strong">{{ $r->number }}</td><td>{{ $r->supplier_code }} &middot; {{ $r->supplier_name }}</td><td>{{ $types[$r->assessment_type] ?? $r->assessment_type }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($r->request_date)->format('d-m-Y') }}</td><td>{{ $methodNames[$r->method_requested] ?? $r->method_requested }}</td>
                        <td><span class="badge {{ $badge[$r->status] ?? 'badge-gray' }}">{{ $statuses[$r->status] ?? $r->status }}</span></td>
                        <td>{{ $r->next_date ? \Illuminate\Support\Carbon::parse($r->next_date)->format('d-m-Y') : '' }}</td>
                        <td class="num"><button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $r->id }})" title="Open"><i class="fa-solid fa-pen-to-square"></i></button></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-clipboard-check"></i>No supplier evaluations.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

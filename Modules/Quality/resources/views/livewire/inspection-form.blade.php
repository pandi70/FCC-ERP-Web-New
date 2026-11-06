@php
    $err = fn (string $f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '';
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $cols = ['qty_accepted' => 'Accepted', 'qty_quarantine' => 'Quarantine', 'qty_quarantine_accepted' => 'Quar. accepted', 'qty_conditional' => 'Cond. accepted', 'qty_rework' => 'Rework', 'qty_rejected' => 'Reject', 'qty_scrap' => 'Scrap', 'qty_nrdc' => 'NRDC'];
@endphp
<form wire:submit="save">
    <div class="toolbar" style="margin-bottom:14px"><a href="{{ route('quality.inspections.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="welcome-banner">
        <div>
            <h2 class="wb-title">{{ $g->grn_no }} &middot; {{ $g->supplier_name }}</h2>
            <p class="wb-sub">GRN date {{ $g->grn_date->format('d-m-Y') }} &middot; PO {{ $g->po_no }} &middot; Invoice / DC {{ $g->invoice_no }} &middot; raised by {{ $g->created_by_code }}@if ($g->stores_remarks) &middot; Stores: {{ $g->stores_remarks }}@endif</p>
        </div>
        <span class="badge badge-blue">{{ $g->statusLabel() }}</span>
    </div>
    @foreach (['grn', 'stock'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list-check"></i>Disposition</h2><span class="muted">Each line must add up to the received quantity.</span></div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th class="num">S.no</th><th>Part number</th><th>Casting / batch</th><th class="num">Received</th>@foreach ($cols as $label)<th class="num">{{ $label }}</th>@endforeach<th></th></tr></thead>
                <tbody>
                @foreach ($g->lines as $l)
                    <tr wire:key="l{{ $l->line_no }}">
                        <td class="num">{{ $l->line_no }}</td>
                        <td class="wrap"><strong>{{ $l->part_number }}</strong><br><span class="muted">{{ \Illuminate\Support\Str::limit((string) $l->description, 60) }}</span>{!! $err("lines.{$l->line_no}") !!}</td>
                        <td>{{ $l->batch_no }}</td><td class="num strong">{{ $qty($l->qty_received) }}</td>
                        @foreach ($cols as $f => $label)<td><input type="number" step="any" min="0" class="form-control" style="min-width:76px;width:76px" aria-label="{{ $label }}" wire:model="lines.{{ $l->line_no }}.{{ $f }}"></td>@endforeach
                        <td><button type="button" class="btn btn-sm btn-outline" wire:click="acceptRest({{ $l->line_no }})" title="Accept the rest"><i class="fa-solid fa-check"></i></button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-tags"></i>Quality status</h2><span class="muted">Needed for every quantity not simply accepted.</span></div>
        <div class="card-body">
            <div class="fgrid">
                <div class="form-group"><label>S.no</label><select class="form-control" wire:model="entry.line_no">@foreach ($g->lines as $l)<option value="{{ $l->line_no }}">{{ $l->line_no }} - {{ $l->part_number }}</option>@endforeach</select></div>
                <div class="form-group"><label>Status</label><select class="form-control" wire:model="entry.option_id"><option value="">—</option>@foreach ($options as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>{!! $err('entry.option_id') !!}</div>
                <div class="form-group"><label>Quantity</label><input type="number" step="any" min="0" class="form-control" wire:model="entry.qty">{!! $err('entry.qty') !!}</div>
                <div class="form-group"><label>Casting number</label><input type="text" class="form-control" maxlength="40" wire:model="entry.batch_no"></div>
            </div>
            <details style="margin-top:10px"><summary class="muted" style="cursor:pointer">Reasons</summary>
                <div style="display:flex;flex-wrap:wrap;margin-top:6px">@foreach ($issues as $k => $n)<label class="form-check"><input type="checkbox" value="{{ $k }}" wire:model="entry.issues"> <span>{{ $n }}</span></label>@endforeach</div>
            </details>
            <button type="button" class="btn btn-outline btn-sm" style="margin-top:10px" wire:click="addEntry"><i class="fa-solid fa-plus"></i> Add status</button>
        </div>
        @if ($entries !== [])
            <div class="table-wrap">
                <table class="list">
                    <thead><tr><th class="num">S.no</th><th>Status</th><th class="num">Qty</th><th>Casting</th><th>Reasons</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($entries as $i => $e)
                        <tr wire:key="e{{ $i }}"><td class="num">{{ $e['line_no'] }}</td><td>{{ $options[$e['option_id']] ?? $e['option_id'] }}</td><td class="num">{{ $qty($e['qty']) }}</td><td>{{ $e['batch_no'] }}</td>
                            <td class="wrap">{{ collect($e['issues'])->map(fn ($k) => $issues[$k] ?? $k)->implode(', ') }}</td>
                            <td><button type="button" class="btn btn-sm btn-danger" wire:click="removeEntry({{ $i }})" title="Remove"><i class="fa-solid fa-xmark"></i></button></td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($register->isNotEmpty())
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-fire"></i>GRN register</h2></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th class="num">S.no</th><th>Casting</th><th>Heat no</th><th>MPI / LPI</th><th>RT</th><th>UT</th><th>PMI</th><th>QA remarks</th></tr></thead>
                <tbody>@foreach ($register as $r)<tr><td class="num">{{ $r->line_no }}</td><td>{{ $r->casting_no }}</td><td>{{ $r->heat_no }}</td><td>{{ $r->mpi_lpi }}</td><td>{{ $r->rt }}</td><td>{{ $r->ut }}</td><td>{{ $r->pmi }}</td><td>{{ $r->qa_remarks }}</td></tr>@endforeach</tbody>
            </table></div>
        </div>
    @endif

    <div class="card">
        <div class="card-body fgrid">
            <div class="form-group"><label>GRN QA date *</label><input type="date" class="form-control" wire:model="form.qa_date">{!! $err('form.qa_date') !!}{!! $err('qa_date') !!}</div>
            <div class="form-group"><label>QC delay reason</label><select class="form-control" wire:model="form.qc_delay_reason_id"><option value="">—</option>@foreach ($reasons as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
            <div class="form-group" style="grid-column:span 2"><label>Remarks by QA</label><input type="text" class="form-control" maxlength="500" wire:model="form.qa_remarks"></div>
            <div class="form-group" style="grid-column:1/-1"><label>Quarantine remarks by QA</label><input type="text" class="form-control" maxlength="500" wire:model="form.quarantine_remarks"></div>
        </div>
    </div>
    <div class="form-actions">
        <a href="{{ route('quality.inspections.index') }}" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-accent" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i> Save GAN</button>
    </div>
</form>

<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif

    @if ($editing)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-envelope-open-text"></i>{{ $editingId ? 'Modify RFQ '.DB::table('pur_rfqs')->where('id', $editingId)->value('number') : 'Request for quotation' }}</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group" style="grid-column:span 2"><label>Supplier *</label>
                        <select class="form-control" wire:model.live="form.supplier_id"><option value="">—</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                        @error('form.supplier_id')<span class="error">{{ $message }}</span>@enderror</div>
                    @foreach (\Modules\Purchase\Livewire\Rfqs::TERMS as $k => $label)
                        <div class="form-group"><label>{{ $label }}</label><input type="text" class="form-control" maxlength="60" wire:model="form.{{ $k }}"></div>
                    @endforeach
                    <div class="form-group" style="grid-column:span 2"><label>Special instruction</label><input type="text" class="form-control" maxlength="150" wire:model="form.special_instruction"></div>
                    <div class="form-group" style="grid-column:span 2"><label>LD clause</label><input type="text" class="form-control" maxlength="150" wire:model="form.ld_clause"></div>
                    <div class="form-group" style="grid-column:1/-1"><label>Notes</label><input type="text" class="form-control" maxlength="300" wire:model="form.notes"></div>
                </div>
                <table class="list" style="margin-top:12px">
                    <thead><tr><th class="num">#</th><th>Part number *</th><th>Description</th><th class="num">Quantity *</th><th>Due date</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($lines as $i => $l)
                        <tr wire:key="rl-{{ $i }}">
                            <td class="num">{{ $i + 1 }}</td>
                            <td><input type="text" class="form-control" wire:model.live.debounce.500ms="lines.{{ $i }}.part_number">@error("lines.$i.part_number")<span class="error">{{ $message }}</span>@enderror</td>
                            <td>{{ \Illuminate\Support\Str::limit((string) ($parts[trim((string) $l['part_number'])] ?? ''), 50) }}</td>
                            <td><input type="number" step="any" class="form-control" style="max-width:110px" wire:model="lines.{{ $i }}.qty">@error("lines.$i.qty")<span class="error">{{ $message }}</span>@enderror</td>
                            <td><input type="date" class="form-control" wire:model="lines.{{ $i }}.required_date"></td>
                            <td><button type="button" class="btn btn-sm btn-outline" wire:click="removeLine({{ $i }})" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline btn-sm" style="margin-top:6px" wire:click="addLine"><i class="fa-solid fa-plus"></i> Add part</button>
                <div class="toolbar" style="justify-content:flex-end;margin-top:12px">
                    <button type="button" class="btn btn-outline" wire:click="$set('editing', false)">Cancel</button>
                    <button type="button" class="btn btn-accent" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Submit</button>
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-envelope-open-text"></i>Requests for quotation ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="RFQ no or supplier"></div>
                @can('purchase.orders.create')<button type="button" class="btn btn-accent btn-sm" wire:click="create"><i class="fa-solid fa-plus"></i> New RFQ</button>@endcan
            </div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>RFQ no</th><th>Date</th><th>Supplier</th><th class="num">Parts</th><th>Raised by</th><th class="num">Actions</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr wire:key="rfq-{{ $r->id }}"><td class="strong">{{ $r->number }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->rfq_date)->format('d-m-Y') }}</td>
                        <td>{{ $r->supplier_code }} &middot; {{ $r->supplier_name }}</td><td class="num">{{ $r->line_count }}</td><td>{{ $r->raised_by }}</td>
                        <td class="num" style="white-space:nowrap">
                            <a href="{{ route('purchase.rfqs.print', $r->id) }}" target="_blank" class="btn btn-sm btn-outline" title="Print"><i class="fa-solid fa-print"></i></a>
                            @can('purchase.orders.create')<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $r->id }})" title="Modify"><i class="fa-solid fa-pen-to-square"></i></button>@endcan
                        </td></tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="fa-solid fa-envelope-open-text"></i>No RFQs.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

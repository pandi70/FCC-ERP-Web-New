@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $err = fn (string $f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '';
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['stock', 'lines', 'order'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @if ($order)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-dolly"></i>Issue against {{ $order->iss_no }} &middot; {{ $order->serial_no }}</h2>
                <div class="toolbar">@can('stores.issue')<button type="button" class="btn btn-outline btn-sm" wire:click="issueAll"><i class="fa-solid fa-check-double"></i> Fill from stock</button>@endcan<button type="button" class="btn btn-outline btn-sm" wire:click="$set('issNo', '')">Close</button></div></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Issue date *</label><input type="date" class="form-control" wire:model="form.issue_date">{!! $err('form.issue_date') !!}{!! $err('issue_date') !!}</div>
                <div class="form-group"><label>Issued to *</label><select class="form-control" wire:model="form.issued_to_code"><option value="">—</option>@foreach ($employees as $c => $name)<option value="{{ $c }}">{{ $name }}</option>@endforeach</select>{!! $err('form.issued_to_code') !!}</div>
                <div class="form-group" style="grid-column:span 2"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="form.remarks"></div>
            </div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th class="num">S.no</th><th>Part number</th><th>Description</th><th>Unit</th><th class="num">Required</th><th class="num">Issued</th><th class="num">Store stock</th><th class="num">Issue now</th></tr></thead>
                <tbody>
                @forelse ($lines as $l)
                    <tr wire:key="l{{ $l->id }}"><td class="num">{{ $l->sno }}</td><td class="strong">{{ $l->part_number }}</td><td>{{ \Illuminate\Support\Str::limit(str_replace(["\r", "\n"], ' ', (string) $l->description), 50) }}</td><td>{{ $l->uom }}</td>
                        <td class="num">{{ $n($l->required) }}</td><td class="num">{{ $n($l->issued) }}</td><td class="num">{{ $n($l->on_hand) }}</td>
                        <td><input type="number" step="any" min="0" class="form-control" style="width:100px;margin-left:auto" wire:model="qty.{{ $l->id }}">{!! $err("lines.{$l->id}") !!}</td></tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-check"></i>Everything on this order is issued.</div></td></tr>
                @endforelse
                </tbody>
            </table></div>
            @if ($lines->isNotEmpty())@can('stores.issue')<div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="save" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i> Save issue slip</button></div>@endcan @endif
            @if ($slips->isNotEmpty())<div class="card-footer muted">Slips: @foreach ($slips as $s){{ $s->issue_no }} ({{ \Illuminate\Support\Carbon::parse($s->issue_date)->format('d-m-Y') }})@if (! $loop->last), @endif @endforeach</div>@endif
        </div>
    @endif
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list-check"></i>Assembly orders ({{ number_format($orders->total()) }})</h2>
            <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Order, serial, WO" wire:model.live.debounce.400ms="search"></div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>Assembly order</th><th>WO no</th><th>Serial no</th><th>BOM</th><th>Date</th><th class="num">Lines</th><th class="num">To issue</th><th>Kit</th><th></th></tr></thead>
            <tbody>
            @forelse ($orders as $o)
                <tr wire:key="o{{ $o->id }}"><td class="strong">{{ $o->iss_no }}</td><td>{{ $o->order_no }}</td><td>{{ $o->serial_no }}</td><td>{{ $o->bom_no }}</td><td>{{ $o->iss_date ? \Illuminate\Support\Carbon::parse($o->iss_date)->format('d-m-Y') : '' }}</td><td class="num">{{ $o->line_count }}</td><td class="num">{{ $o->open_lines ?: '' }}</td><td>{{ $o->kit_on ? \Illuminate\Support\Carbon::parse($o->kit_on)->format('d-m-Y') : '' }}@if (! $o->kit_on && $o->system_generated)@can('stores.kit')<button type="button" class="btn btn-sm btn-outline" wire:click="requestKit('{{ $o->iss_no }}')">Request kit</button>@endcan @endif</td>
                    <td><div class="toolbar"><button type="button" class="btn btn-sm btn-edit" wire:click="open('{{ $o->iss_no }}')" title="Open"><i class="fa-solid fa-dolly"></i></button><a href="{{ route('stores.assembly-orders.print', $o->iss_no) }}" target="_blank" class="btn btn-sm btn-outline" title="Print"><i class="fa-solid fa-print"></i></a>@can('stores.assembly-order')<button type="button" class="btn btn-sm btn-danger" wire:click="reverse('{{ $o->iss_no }}')" wire:confirm="Reverse this assembly order?" title="Reverse"><i class="fa-solid fa-rotate-left"></i></button>@endcan</div></td></tr>
            @empty
                <tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-list-check"></i>No assembly orders found.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="pager">{{ $orders->links() }}</div>
    </div>
</div>

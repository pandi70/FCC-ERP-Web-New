@php
    $n = fn ($v) => (float) $v == 0.0 ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $err = fn (string ...$fields) => collect($fields)->map(fn ($f) => $errors->has($f) ? '<span class="error">'.e($errors->first($f)).'</span>' : '')->implode('');
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @error('order')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
    @can('machineshop.log')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clipboard-list"></i>New log entry</h2></div>
            <div class="card-body fgrid">
                <div class="form-group"><label>Shop order *</label><input type="text" class="form-control" placeholder="e.g. SO2510002" wire:model.live.debounce.500ms="orderNo">{!! $err('order_no') !!}</div>
                <div class="form-group"><label>Date *</label><input type="date" class="form-control" wire:model="form.log_date">{!! $err('form.log_date', 'log_date') !!}</div>
                <div class="form-group"><label>Shift *</label><select class="form-control" wire:model="form.shift"><option>G</option><option>1</option><option>2</option></select>{!! $err('shift') !!}</div>
                <div class="form-group"><label>Operator *</label><select class="form-control" wire:model="form.operator_code"><option value="">—</option>@foreach ($employees as $c => $name)<option value="{{ $c }}">{{ $name }}</option>@endforeach</select>{!! $err('operator_code') !!}</div>
                <div class="form-group" style="grid-column:span 2"><label>Operation *</label><select class="form-control" wire:model="form.seq"><option value="">—</option>@foreach ($steps as $s)<option value="{{ $s->sno }}">{{ $s->sno }}. {{ $s->op }} on {{ $s->machine }} (pending {{ (float) $s->pending }})</option>@endforeach</select>{!! $err('form.seq', 'seq') !!}</div>
                <div class="form-group" style="align-self:end"><label style="display:flex;gap:6px;align-items:center"><input type="checkbox" wire:model="form.rework"> Rework</label></div>
                <div class="form-group"><label>Operation qty *</label><input type="number" step="any" min="0" class="form-control" wire:model="form.op_qty">{!! $err('form.op_qty', 'op_qty') !!}</div>
                @foreach (['acc_qty' => 'Accepted', 'rw_qty' => 'Rework', 'rej_qty' => 'Rejected', 'not_completed_qty' => 'Not completed'] as $f => $label)<div class="form-group"><label>{{ $label }}</label><input type="number" step="any" min="0" class="form-control" wire:model="form.{{ $f }}"></div>@endforeach
                <div class="form-group"><label>Start</label><input type="datetime-local" class="form-control" wire:model="form.start_at"></div>
                <div class="form-group"><label>End</label><input type="datetime-local" class="form-control" wire:model="form.end_at">{!! $err('end_at') !!}</div>
                <div class="form-group"><label>Setting (min)</label><input type="number" min="0" class="form-control" wire:model="form.setting_min"></div>
                <div class="form-group"><label>Breakdown (min)</label><input type="number" min="0" class="form-control" wire:model="form.breakdown_min"></div>
                <div class="form-group" style="grid-column:1/-1"><label>Remarks</label><input type="text" class="form-control" maxlength="300" wire:model="form.remarks"></div>
            </div>
            <div class="card-footer form-actions"><button type="button" class="btn btn-accent" wire:click="save" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
        </div>
    @endcan
    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-list"></i>Log sheet ({{ number_format($rows->total()) }})</h2></div>
        <div class="table-wrap"><table class="list"><thead><tr><th>Date</th><th>Shift</th><th>Operator</th><th>Shop order</th><th class="num">Seq</th><th>Machine</th><th>Op</th><th class="num">Qty</th><th class="num">Acc</th><th class="num">Rework</th><th class="num">Rej</th><th class="num">Not done</th><th class="num">Cycle min</th><th>Remarks</th></tr></thead>
            <tbody>@forelse ($rows as $r)<tr wire:key="g{{ $r->id }}"><td>{{ \Illuminate\Support\Carbon::parse($r->log_date)->format('d-m-Y') }}</td><td>{{ $r->shift }}</td><td>{{ $r->operator_code }}</td><td class="strong">{{ $r->order_no }}</td><td class="num">{{ $r->seq }}</td><td>{{ $r->machine_code }}</td><td>{{ $r->op_code }}</td><td class="num">{{ $n($r->op_qty) }}</td><td class="num">{{ $n($r->acc_qty) }}</td><td class="num">{{ $n($r->rw_qty) }}</td><td class="num">{{ $n($r->rej_qty) }}</td><td class="num">{{ $n($r->not_completed_qty) }}</td><td class="num">{{ $r->cycle_min ?: '' }}</td><td>{{ $r->remarks }}</td></tr>
            @empty<tr><td colspan="14"><div class="empty-state"><i class="fa-solid fa-clipboard-list"></i>No log entries.</div></td></tr>@endforelse</tbody></table></div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>
</div>

@php
    $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : '';
    $n = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $title = ['air' => 'Assembly inspection request', 'quality' => 'Assembly acceptance note (Quality)', 'stores' => 'Assembly acceptance note (Stores)'][$mode];
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif

    {{-- Assembly: the order chosen for a new AIR, or the AIR being changed --}}
    @if ($mode === 'air' && ($issNo !== '' || $aanNo !== ''))
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clipboard-question"></i>{{ $aanNo !== '' ? "Change {$aanNo}" : 'Raise AIR' }} &middot; {{ $order?->iss_no }}</h2>
                <button type="button" class="btn btn-sm btn-outline" wire:click="cancel"><i class="fa-solid fa-xmark"></i> Close</button></div>
            <div class="card-body">
                <p class="muted">Work order {{ $order?->order_no }} &middot; serial {{ $order?->serial_no ?: '-' }} &middot; part {{ $order?->part_number ?: '-' }} &middot; ordered {{ $n($order?->ord_qty) }}
                    @if ($pending !== null) &middot; <strong>pending {{ $n($pending) }}</strong>@endif</p>
                <div class="fgrid">
                    <div class="form-group"><label>Quantity</label><input type="number" step="any" min="0" class="form-control" wire:model="form.qty">@error('qty')<span class="error">{{ $message }}</span>@enderror @error('iss_no')<span class="error">{{ $message }}</span>@enderror</div>
                    @if ($aanNo === '')<div class="form-group"><label>AIR date</label><input type="date" class="form-control" wire:model="form.aan_date">@error('aan_date')<span class="error">{{ $message }}</span>@enderror</div>@endif
                    <div class="form-group"><label>Assembled by (emp code)</label><input type="text" class="form-control" wire:model="form.assembled_by_code">@error('assembled_by_code')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Assembled on</label><input type="date" class="form-control" wire:model="form.assembled_on"></div>
                    <div class="form-group"><label>Tested by (emp code)</label><input type="text" class="form-control" wire:model="form.tested_by_code">@error('tested_by_code')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Tested on</label><input type="date" class="form-control" wire:model="form.tested_on"></div>
                    <div class="form-group"><label>Delay reason</label><select class="form-control" wire:model="form.delay_reason_id"><option value="">-</option>@foreach ($reasons as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>@error('delay_reason_id')<span class="error">{{ $message }}</span>@enderror</div>
                </div>
                <h3 style="font-size:14px;margin:12px 0 6px">Actuator</h3>
                <div class="fgrid">
                    <div class="form-group"><label>Actuator running serial no.</label><input type="text" class="form-control" wire:model="form.act_serial_no">@error('act_serial_no')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Test pressure</label><input type="number" step="any" class="form-control" wire:model="form.act_test_pressure"></div>
                    <div class="form-group"><label>Instrument used</label><input type="text" class="form-control" wire:model="form.act_instrument"></div>
                    <div class="form-group"><label>Allowed leak</label><input type="text" class="form-control" wire:model="form.act_allowed_leak"></div>
                    <div class="form-group"><label>Time</label><input type="text" class="form-control" wire:model="form.act_time"></div>
                    <div class="form-group"><label>Result</label><input type="text" class="form-control" wire:model="form.act_result"></div>
                </div>
                @error('spec_ack')<label class="form-check" style="margin-top:8px"><input type="checkbox" wire:model="form.spec_ack"> <span class="error">{{ $message }}</span></label>@enderror
            </div>
            <div class="card-footer"><button type="button" class="btn btn-primary" wire:click="saveAir"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
        </div>
    @endif

    {{-- Quality / Stores: the AAN chosen --}}
    @if ($mode !== 'air' && $selected)
        @php $initial = $selected->init_on === null; @endphp
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-clipboard-check"></i>{{ $selected->aan_no }} &middot; {{ $mode === 'stores' ? 'Store receipt' : ($initial ? 'Initial inspection' : ($stage === 'cert' ? 'Certification pack' : 'Final inspection')) }}</h2>
                <button type="button" class="btn btn-sm btn-outline" wire:click="cancel"><i class="fa-solid fa-xmark"></i> Close</button></div>
            <div class="card-body">
                <p class="muted">Order {{ $selected->iss_no }} &middot; WO {{ $selected->wo_no }} &middot; serial {{ $selected->serial_no ?: '-' }} &middot; AIR {{ $d($selected->aan_date) }} for {{ $n($selected->qty_recd) }}
                    @if (! $initial) &middot; initial: accepted {{ $n($selected->init_acc_qty) }}, returned {{ $n($selected->init_ret_qty) }} on {{ $d($selected->init_on) }}@endif
                    @if ($selected->final_on) &middot; final: accepted {{ $n($selected->qty_acc) }}, returned {{ $n($selected->qty_ret) }} on {{ $d($selected->final_on) }}@endif</p>
                @if ($mode === 'quality' && $stage !== 'cert')
                    @if (! $initial && ! $tpiCleared)<div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> TPI is not completed for this serial number.</div>@endif
                    <div class="fgrid">
                        <div class="form-group"><label>Accepted</label><input type="number" step="any" min="0" class="form-control" wire:model="form.acc">@error('acc')<span class="error">{{ $message }}</span>@enderror</div>
                        <div class="form-group"><label>Returned</label><input type="number" step="any" min="0" class="form-control" wire:model="form.ret"></div>
                        <div class="form-group"><label>{{ $initial ? 'Initial' : 'Final' }} inspection date</label><input type="date" class="form-control" wire:model="form.date">@error('date')<span class="error">{{ $message }}</span>@enderror</div>
                        @if ($initial)<div class="form-group"><label>Actuator running serial no.</label><input type="text" class="form-control" wire:model="form.act_serial_no"></div>
                        @else<div class="form-group"><label>Traceability</label><input type="text" class="form-control" wire:model="form.traceability"></div>@endif
                    </div>
                    <div class="toolbar" style="margin:8px 0">
                        <span class="muted">Checked by function:</span>
                        @foreach ($checks as $key => $label)<label class="form-check"><input type="checkbox" wire:model="form.checks.{{ $key }}"> <span>{{ $label }}</span></label>@endforeach
                    </div>
                    <div class="form-group"><label>Remarks</label><input type="text" class="form-control" wire:model="form.remarks" maxlength="300"></div>
                    @if (! $initial)
                        <div class="toolbar" style="margin-top:8px"><span class="muted">Certification pack done:</span>
                            <label class="form-check"><input type="radio" value="yes" wire:model="form.cert_pack"> <span>Yes</span></label>
                            <label class="form-check"><input type="radio" value="no" wire:model="form.cert_pack"> <span>No</span></label>
                            @error('cert_pack')<span class="error">{{ $message }}</span>@enderror</div>
                    @endif
                @elseif ($mode === 'stores')
                    <div class="fgrid">
                        <div class="form-group"><label>Received quantity</label><input type="number" step="any" min="0" class="form-control" wire:model="form.qty">@error('qty')<span class="error">{{ $message }}</span>@enderror</div>
                        <div class="form-group"><label>Receipt date</label><input type="date" class="form-control" wire:model="form.date">@error('date')<span class="error">{{ $message }}</span>@enderror</div>
                    </div>
                @endif
            </div>
            <div class="card-footer">
                @if ($mode === 'quality' && $stage === 'cert')
                    @can('assembly.aan.quality')<button type="button" class="btn btn-primary" wire:click="certify"><i class="fa-solid fa-certificate"></i> Mark certification pack done</button>@endcan
                @elseif ($mode === 'quality')
                    @can('assembly.aan.quality')<button type="button" class="btn btn-primary" wire:click="saveInspection"><i class="fa-solid fa-floppy-disk"></i> Save</button>@endcan
                @else
                    @can('assembly.aan.stores')<button type="button" class="btn btn-primary" wire:click="receive"><i class="fa-solid fa-warehouse"></i> Receive</button>@endcan
                @endif
            </div>
        </div>
    @endif

    {{-- Assembly: orders with quantity ready --}}
    @if ($mode === 'air')
        <div class="card" style="margin-top:14px">
            <div class="card-header"><h2><i class="fa-solid fa-boxes-stacked"></i>Assembly orders ready for AIR ({{ $orders->count() }})</h2>
                <input type="text" class="form-control" style="max-width:260px" wire:model.live.debounce.300ms="search" placeholder="Order, WO or serial" aria-label="Search"></div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Assembly order</th><th>WO number</th><th>Serial number</th><th>Tag</th><th>Part number</th><th class="num">Ordered</th><th class="num">Offered</th><th class="num">Returned</th><th class="num">Pending</th><th></th></tr></thead>
                <tbody>
                @forelse ($orders as $o)
                    <tr wire:key="o-{{ $o->iss_no }}"><td class="strong">{{ $o->iss_no }}</td><td>{{ $o->order_no }}</td><td>{{ $o->serial_no }}</td><td>{{ $o->tag_no }}</td><td>{{ $o->part_number }}</td>
                        <td class="num">{{ $n($o->ord_qty) }}</td><td class="num">{{ $n($o->comp_qty) }}</td><td class="num">{{ $n($o->ret_qty) }}</td><td class="num strong">{{ $n($o->pending) }}</td>
                        <td class="num">@canany(['assembly.air', 'assembly.air.spares'])<button type="button" class="btn btn-sm btn-primary" wire:click="pickOrder('{{ $o->iss_no }}')"><i class="fa-solid fa-plus"></i> AIR</button>@endcanany</td></tr>
                @empty
                    <tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-boxes-stacked"></i>No assembly order has quantity ready for an AIR.</div></td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
    @endif

    {{-- AANs --}}
    <div class="card" style="margin-top:14px">
        <div class="card-header"><h2><i class="fa-solid fa-clipboard-check"></i>{{ $title }} ({{ $rows->count() }})</h2>
            <div class="toolbar">
                <select class="form-control" wire:model.live="stage" aria-label="Stage">@foreach ($stages as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                @if ($mode !== 'air')<input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="AAN, order, WO or serial" aria-label="Search">@endif
            </div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>AAN</th><th>Date</th><th>Assembly order</th><th>WO number</th><th>Serial number</th><th class="num">AIR qty</th><th class="num">Initial acc.</th><th class="num">Final acc.</th><th class="num">Returned</th><th>TPI</th><th>Cert. pack</th><th class="num">Stores</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="a-{{ $r->aan_no }}"><td class="strong">{{ $r->aan_no }}</td><td>{{ $d($r->aan_date) }}</td><td>{{ $r->iss_no }}</td><td>{{ $r->wo_no }}</td><td>{{ $r->serial_no }}</td>
                    <td class="num">{{ $n($r->qty_recd) }}</td><td class="num">{{ $n($r->init_acc_qty) }}</td><td class="num">{{ $n($r->qty_acc) }}</td><td class="num">{{ $n((float) $r->init_ret_qty + (float) $r->qty_ret) ?: '' }}</td>
                    <td>@if ($r->tpi_status)<span class="badge {{ in_array($r->tpi_status, ['Completed', 'Cancelled']) || $r->tpi_applicable === 0 ? 'badge-green' : 'badge-blue' }}">{{ $r->tpi_applicable === 0 ? 'Not applicable' : $r->tpi_status }}</span>@endif</td>
                    <td>{{ $r->cert_pack ? 'Yes' : '' }}</td><td class="num">{{ $n($r->store_recd_qty) }}</td>
                    <td class="num">
                        @if ($mode === 'air' && $r->init_on === null)
                            @canany(['assembly.air', 'assembly.air.spares'])<button type="button" class="btn btn-sm btn-edit" wire:click="pickAan('{{ $r->aan_no }}')" title="Change"><i class="fa-solid fa-pen-to-square"></i></button>@endcanany
                        @elseif ($mode === 'quality' && ($r->final_on === null || $stage === 'cert') && ($r->init_on === null || (float) $r->init_acc_qty > 0))
                            @can('assembly.aan.quality')<button type="button" class="btn btn-sm btn-edit" wire:click="pickAan('{{ $r->aan_no }}')" title="Inspect"><i class="fa-solid fa-pen-to-square"></i></button>@endcan
                        @elseif ($mode === 'stores' && $r->final_on && (float) $r->qty_acc > 0 && ! $r->store_on)
                            @can('assembly.aan.stores')<button type="button" class="btn btn-sm btn-edit" wire:click="pickAan('{{ $r->aan_no }}')" title="Receive"><i class="fa-solid fa-warehouse"></i></button>@endcan
                        @endif
                    </td></tr>
            @empty
                <tr><td colspan="13"><div class="empty-state"><i class="fa-solid fa-clipboard-check"></i>Nothing here.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
</div>

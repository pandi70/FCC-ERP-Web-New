<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['plan', 'report'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach
    @can('ppc.validation')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-vial-circle-check"></i>Add a test</h2></div>
            <div class="card-body">
                <div class="fgrid">
                    <div class="form-group"><label>WO number *</label><input type="text" class="form-control" wire:model="request.wo_no">@error('request.wo_no')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Serial number *</label><input type="text" class="form-control" wire:model="request.serial_no">@error('request.serial_no')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Test type *</label><select class="form-control" wire:model.live="request.test_type"><option value="">Choose</option>@foreach ($testTypes as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>@error('request.test_type')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group" style="grid-column:span 2"><label>Test *</label><select class="form-control" wire:model="request.test_code"><option value="">Choose</option>@foreach ($tests as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select>@error('request.test_code')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Requested by</label><select class="form-control" wire:model="request.requested_by"><option>FCC</option><option>Customer</option></select></div>
                    <div class="form-group"><label>TPI plan</label><select class="form-control" wire:model="request.tpi_scope"><option value="">None</option>@foreach ($scopes as $c => $t)<option value="{{ $c }}">{{ $t }}</option>@endforeach</select></div>
                </div>
                <button type="button" class="btn btn-primary" wire:click="raise"><i class="fa-solid fa-plus"></i> Add</button>
            </div>
        </div>
    @endcan
    <div class="card" style="margin-top:14px">
        <div class="card-header"><h2><i class="fa-solid fa-vial-circle-check"></i>Tests ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <select class="form-control" wire:model.live="state" aria-label="Status"><option value="">All</option><option value="open">Request raised</option><option value="done">Completed</option></select>
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="WO, serial or test"></div>
            </div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>WO number</th><th>Serial number</th><th>Test type</th><th>Test</th><th>Responsibility</th><th>MS-5C</th><th>Status</th><th>Test plan date</th><th>Report number</th><th>Reference serial</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="v-{{ $r->id }}"><td class="strong">{{ $r->wo_no }}</td><td>{{ $r->serial_no }}</td><td>{{ $r->type_name }}</td><td>{{ $r->test_name }}</td><td>{{ $r->responsibility }}</td><td>{{ $r->ms5c_date ? \Illuminate\Support\Carbon::parse($r->ms5c_date)->format('d-m-Y') : '' }}</td><td>{{ $r->report_no ? 'Completed' : 'Request raised' }}</td>
                    <td>{{ $r->plan_date ? \Illuminate\Support\Carbon::parse($r->plan_date)->format('d-m-Y') : '' }}
                        @can('ppc.validation')@if (! $r->report_no)<div class="toolbar"><input type="date" class="form-control" style="max-width:150px" wire:model="planDates.{{ $r->id }}" aria-label="Plan date"><button type="button" class="btn btn-sm btn-outline" wire:click="savePlan({{ $r->id }})">Save</button></div>@endif @endcan</td>
                    <td>{{ $r->report_no }}
                        @can('ppc.validation')@if (! $r->report_no)<input type="text" class="form-control" style="max-width:150px" maxlength="40" wire:model="reports.{{ $r->id }}" aria-label="Report number">@endif @endcan</td>
                    <td>{{ $r->refer_serial }}
                        @can('ppc.validation')@if (! $r->report_no)<div class="toolbar"><input type="text" class="form-control" style="max-width:150px" maxlength="40" wire:model="refers.{{ $r->id }}" aria-label="Reference serial"><button type="button" class="btn btn-sm btn-outline" wire:click="saveReport({{ $r->id }})">Save</button></div>@endif @endcan</td></tr>
            @empty
                <tr><td colspan="10"><div class="empty-state"><i class="fa-solid fa-vial-circle-check"></i>No tests planned.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if ($rows->hasPages())<div class="pager">{{ $rows->links('partials.pager') }}</div>@endif
    </div>
</div>

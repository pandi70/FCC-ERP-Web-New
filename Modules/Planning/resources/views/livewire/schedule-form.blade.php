@php
    $editable = ! $readOnly;
    $d = fn ($v) => $v ? date('d-m-Y', strtotime($v)) : '—';
    $statusBadge = ['draft' => ['badge-yellow', 'Draft'], 'saved' => ['badge-blue', 'Saved - awaiting release'], 'released' => ['badge-green', 'Released for manufacturing']];
    $lineModels = $wo->lines->keyBy('id');
    $crApproved = $wo->contractReview?->stage === 'approved';
    $uploaded = collect($rows)->filter(fn ($r) => ! empty($r['days']))->count();
@endphp
<div x-data="{ days: false }">
    <div class="toolbar" style="margin-bottom:16px;justify-content:space-between">
        <a href="{{ route('planning.schedules.index', ['mode' => $schedule?->status ?? 'new']) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to manufacturing schedule</a>
        <div class="toolbar">
            @can('sales.croe.view')
                <a href="{{ route('sales.croe.show', ['workOrder' => $wo, 'mode' => 'view']) }}" class="btn btn-sm btn-outline"><i class="fa-solid fa-file-contract"></i> Contract review {{ $wo->wo_no }}</a>
            @endcan
        </div>
    </div>

    @if ($notice)
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>
    @endif
    @if ($errors->has('schedule'))
        <div class="alert alert-danger" style="display:block"><ul style="margin-left:18px">@foreach ($errors->get('schedule') as $m)<li>{{ $m }}</li>@endforeach</ul></div>
    @elseif ($errors->any())
        <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>
    @endif

    <div class="welcome-banner" style="border-left-color:{{ $schedule?->status === 'released' ? '#16a34a' : 'var(--accent)' }}">
        <div>
            <h2 class="wb-title">{{ $wo->wo_no }} &middot; {{ $wo->customer->company_name }}</h2>
            <p class="wb-sub">PO {{ $wo->customer_po_no }} received {{ $d($wo->po_receipt_date?->format('Y-m-d')) }} &middot; {{ $wo->valve_qty }} valve(s), {{ $wo->spare_qty }} spare(s) &middot; {{ $wo->lines->count() }} serial no(s)
                &middot; CR {{ $crApproved ? 'released, issue '.$wo->contractReview->issue_no : ($wo->contractReview?->stage ?? 'not started') }}</p>
        </div>
        <div class="toolbar">
            @if ($schedule)
                <span class="badge {{ $statusBadge[$schedule->status][0] }}" style="font-size:.8rem">{{ $statusBadge[$schedule->status][1] }}</span>
                <span class="badge badge-gray" style="font-size:.8rem">{{ $schedule->issue_no ? 'Issue '.$schedule->issue_no : 'Not released yet' }}</span>
            @else
                <span class="badge badge-gray" style="font-size:.8rem">Not planned</span>
            @endif
        </div>
    </div>

    @if (! $schedule && ! $crApproved)
        <div class="card"><div class="card-body"><div class="empty-state">
            <i class="fa-solid fa-calendar-days"></i>Planning starts once the contract review of {{ $wo->wo_no }} is approved.
        </div></div></div>
    @else
        @if ($editable)
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-file-excel"></i>Step 1 &middot; Milestone days</h2>
                    <div class="toolbar">
                        <a href="{{ route('planning.schedules.template', $wo) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-file-excel"></i> Download Manufacturing Schedule sheet</a>
                        <input type="file" wire:model="sheet" accept=".xlsx,.xls,.xlsm" class="form-control" style="width:220px">
                        <button type="button" class="btn btn-outline btn-sm" wire:click="upload" @disabled(! $sheet)><i class="fa-solid fa-upload"></i> Upload</button>
                    </div>
                </div>
                <div class="card-body">
                    <p class="muted">Fill the days of each milestone (MS-1 to MS-6 and their sub-milestones), the kits group (MS-4BLot) and the shipment group (MS-6BLot) per serial number, from row 4.
                        Ex-works date and CDD come from the contract review. {{ $uploaded }} of {{ count($rows) }} serial number(s) have milestone days.</p>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-boxes-stacked"></i>Steps 2 and 3 &middot; Dates per group</h2></div>
                <div class="card-body">
                    <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:14px">
                        <fieldset class="toolbar" style="align-items:flex-end;flex-wrap:wrap">
                            <div class="form-group"><label>Kits group (MS-4BLot)</label>
                                <select class="form-control" wire:model="kitLot"><option value="">—</option>@foreach ($kitLots as $lot)<option value="{{ $lot }}">{{ $lot }}</option>@endforeach<option value="*">All serial numbers</option></select>
                                @error('kitLot') <span class="error">{{ $message }}</span> @enderror</div>
                            <div class="form-group"><label>Kit issue date (MS-4BM)</label><input type="date" class="form-control" wire:model="kitDate">@error('kitDate') <span class="error">{{ $message }}</span> @enderror</div>
                            <button type="button" class="btn btn-outline btn-sm" wire:click="applyKitDate"><i class="fa-solid fa-check"></i> Apply</button>
                        </fieldset>
                        <fieldset class="toolbar" style="align-items:flex-end;flex-wrap:wrap">
                            <div class="form-group"><label>Shipment group (MS-6BLot)</label>
                                <select class="form-control" wire:model="shipLot"><option value="">—</option>@foreach ($shipLots as $lot)<option value="{{ $lot }}">{{ $lot }}</option>@endforeach<option value="*">All serial numbers</option></select>
                                @error('shipLot') <span class="error">{{ $message }}</span> @enderror</div>
                            <div class="form-group"><label>Shipment date (MS-6BM)</label><input type="date" class="form-control" wire:model="shipDate">@error('shipDate') <span class="error">{{ $message }}</span> @enderror</div>
                            <button type="button" class="btn btn-outline btn-sm" wire:click="applyShipmentDate"><i class="fa-solid fa-check"></i> Apply</button>
                        </fieldset>
                    </div>
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-calendar-days"></i>Manufacturing schedule</h2>
                <button type="button" class="btn btn-outline btn-sm" x-on:click="days = ! days"><i class="fa-solid fa-table"></i> <span x-text="days ? 'Hide milestone days' : 'Show milestone days'"></span></button>
            </div>
            <div class="table-wrap">
                <table class="list">
                    <thead>
                    <tr>
                        <th>Serial no</th><th>Tag / part no</th><th>PO receipt</th><th>MS-1 spec</th><th>MS-2 BOM</th><th>MS-3 PO</th>
                        <th>MS-4A kit (fwd)</th><th>MS-4B kit (req)</th><th>Kits group</th><th>MS-4BM kit issue</th><th>MS-4C revised</th>
                        <th>MS-5B production</th><th>MS-5C revised</th><th>MS-6B shipment</th><th>Ship group</th><th>MS-6BM shipment</th><th>MS-6C revised</th>
                        <th>Ex-works</th><th>CDD</th><th class="num">Lead weeks</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $id => $r)
                        @php
                            $isLate = in_array($id, $late, true);
                        @endphp
                        <tr wire:key="row-{{ $id }}">
                            <td class="strong" style="white-space:nowrap">{{ $lineModels[$id]->serial_no ?? '' }}</td>
                            <td>{{ $lineModels[$id]->tag_no ?? $lineModels[$id]->part_no ?? '' }}</td>
                            <td style="white-space:nowrap">{{ $d($r['po_receipt_date'] ?? null) }}</td>
                            @foreach (['ms1_date', 'ms2_date', 'ms3_date'] as $f)
                                <td style="white-space:nowrap">{{ $d($r[$f] ?? null) }}</td>
                            @endforeach
                            <td style="white-space:nowrap" @style(['color:#b91c1c;font-weight:600' => $isLate])>{{ $d($r['ms4a_date'] ?? null) }}</td>
                            <td style="white-space:nowrap">{{ $d($r['ms4b_date'] ?? null) }}</td>
                            @if ($editable)
                                <td><input type="text" class="form-control" style="min-width:70px" wire:model.blur="rows.{{ $id }}.kit_lot">@error("rows.$id.kit_lot") <span class="error">{{ $message }}</span> @enderror</td>
                                <td style="white-space:nowrap">{{ $d($r['ms4bm_date'] ?? null) }}</td>
                                <td><input type="date" class="form-control" wire:model="rows.{{ $id }}.ms4c_date"></td>
                                <td style="white-space:nowrap">{{ $d($r['ms5b_date'] ?? null) }}</td>
                                <td><input type="date" class="form-control" wire:model="rows.{{ $id }}.ms5c_date"></td>
                                <td style="white-space:nowrap">{{ $d($r['ms6b_date'] ?? null) }}</td>
                                <td><input type="text" class="form-control" style="min-width:70px" wire:model.blur="rows.{{ $id }}.shipment_lot">@error("rows.$id.shipment_lot") <span class="error">{{ $message }}</span> @enderror</td>
                                <td style="white-space:nowrap">{{ $d($r['ms6bm_date'] ?? null) }}</td>
                                <td><input type="date" class="form-control" wire:model="rows.{{ $id }}.ms6c_date"></td>
                            @else
                                <td>{{ $r['kit_lot'] ?? '' }}</td>
                                @foreach (['ms4bm_date', 'ms4c_date', 'ms5b_date', 'ms5c_date', 'ms6b_date'] as $f)
                                    <td style="white-space:nowrap">{{ $d($r[$f] ?? null) }}</td>
                                @endforeach
                                <td>{{ $r['shipment_lot'] ?? '' }}</td>
                                @foreach (['ms6bm_date', 'ms6c_date'] as $f)
                                    <td style="white-space:nowrap">{{ $d($r[$f] ?? null) }}</td>
                                @endforeach
                            @endif
                            <td style="white-space:nowrap">{{ $d($r['exworks_date'] ?? null) }}</td>
                            <td style="white-space:nowrap">{{ $d($r['cdd'] ?? null) }}</td>
                            <td class="num">{{ $r['total_lead_weeks'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="table-wrap" x-show="days" x-cloak style="margin-top:12px">
                <table class="list">
                    <thead>
                    <tr><th>Serial no</th>@foreach ($milestones as $code => $m)<th class="num" title="{{ $m[0] }}" style="white-space:nowrap">{{ $code }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $id => $r)
                        <tr wire:key="days-{{ $id }}">
                            <td class="strong" style="white-space:nowrap">{{ $lineModels[$id]->serial_no ?? '' }}</td>
                            @foreach ($milestones as $code => $m)
                                <td class="num" @style(['font-weight:600' => count($m) > 2])>{{ $r['days'][$code] ?? '' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="card-body">
                <p class="muted"><i class="fa-solid fa-circle-info"></i>
                    Forward from PO receipt: MS-1, MS-2, MS-3 and MS-4A (kit issue) add each milestone's days. Reverse from the ex-works date: MS-6B = ex-works, MS-5B = MS-6B &minus; MS-6 days, MS-4B = MS-5B &minus; MS-5 days.
                    A main milestone without its own days uses the sum of its sub-milestones. The kit issue date of a group sets MS-5B = MS-4BM + MS-5 days and MS-6B = MS-5B + MS-6 days.
                    Lead weeks = (MS-6BM &minus; PO receipt) &divide; 7. MS-4A in red is later than the kit issue needed to meet ex-works.</p>
                <div class="form-group" style="margin-top:10px">
                    <label>Remarks</label>
                    <textarea class="form-control" rows="2" wire:model="remarks" @disabled(! $editable)></textarea>
                </div>
            </div>
        </div>

        <div class="toolbar" style="justify-content:flex-end;margin-top:12px">
            @if ($editable)
                <button type="button" class="btn btn-outline" wire:click="saveDraft"><i class="fa-solid fa-floppy-disk"></i> Save draft</button>
                <button type="button" class="btn btn-accent" wire:click="submit" wire:confirm="Save the schedule for release? Missing kit issue or shipment dates will be listed."><i class="fa-solid fa-check-double"></i> Save</button>
            @endif
            @if ($schedule?->status === 'saved' && ! $viewOnly)
                @can('planning.schedule.release')
                    <button type="button" class="btn btn-accent" wire:click="release" wire:confirm="Release {{ $wo->wo_no }} for manufacturing?"><i class="fa-solid fa-industry"></i> Release for manufacturing</button>
                @endcan
            @endif
            @if ($schedule?->status === 'released' && ! $viewOnly)
                @can('planning.schedule.update')
                    <button type="button" class="btn btn-edit" wire:click="amend" wire:confirm="Reopen the released schedule for changes?"><i class="fa-solid fa-pen-to-square"></i> Amend</button>
                @endcan
            @endif
        </div>
    @endif
</div>

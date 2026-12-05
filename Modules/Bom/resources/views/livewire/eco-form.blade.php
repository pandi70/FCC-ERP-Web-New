@php
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $yesNo = fn ($v) => $v === null ? '' : ($v ? 'Yes' : 'No');
    $badge = ['requested' => 'badge-yellow', 'rejected' => 'badge-red', 'accepted' => 'badge-blue', 'draft' => 'badge-blue', 'approval' => 'badge-yellow', 'approved' => 'badge-green', 'short_closed' => 'badge-gray', 'verified' => 'badge-green'][$status] ?? 'badge-gray';
@endphp
<div>
    <div class="toolbar" style="margin-bottom:14px;justify-content:space-between">
        <a href="{{ route('bom.ecos.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar">
            @if ($status === 'draft')
                @can('bom.eco.raise')<button type="button" class="btn btn-primary btn-sm" wire:click="issue" wire:confirm="Issue {{ $e->eco_no }} for approval?"><i class="fa-solid fa-paper-plane"></i> Issue for approval</button>@endcan
            @elseif ($status === 'approval')
                @can('bom.eco.approve')
                    <button type="button" class="btn btn-primary btn-sm" wire:click="approve" wire:confirm="Approve {{ $e->eco_no }}? Document {{ $e->doc_no }} moves to issue {{ ($document->issue_no ?? 0) + 1 }}."><i class="fa-solid fa-check"></i> Approve</button>
                    <button type="button" class="btn btn-outline btn-sm" wire:click="returnEco"><i class="fa-solid fa-rotate-left"></i> Return for correction</button>
                @endcan
            @endif
            @if (in_array($status, ['accepted', 'draft', 'approval'], true))
                @can('bom.eco.approve')<button type="button" class="btn btn-outline btn-sm" wire:click="shortClose" wire:confirm="Short-close {{ $e->eco_no }}?"><i class="fa-solid fa-ban"></i> Short-close</button>@endcan
            @endif
        </div>
    </div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
    @foreach (['eco', 'cm', 'interchangeable', 'reason'] as $k)@error($k)<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror @endforeach

    <div class="welcome-banner">
        <div>
            <h2 class="wb-title">{{ $e->eco_no }} &middot; {{ $types[$e->eco_type] ?? $e->eco_type }}</h2>
            <p class="wb-sub">{{ $docTypes[$e->doc_type][0] ?? '' }} {{ $e->doc_no }}, issue {{ $e->issue_no }}@if ($e->new_issue_no) &rarr; {{ $e->new_issue_no }} @endif @if ($e->part_reference) &middot; {{ $e->part_reference }} @endif &middot; raised by {{ $e->requested_by_code }} on {{ $date($e->requested_on) }}</p>
            <p class="wb-sub">{{ $e->request_text }}</p>
        </div>
        <span class="badge {{ $badge }}">{{ $statuses[$status] }}</span>
    </div>

    @if ($status === 'requested')
        @can('bom.eco.accept')
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-scale-balanced"></i>Decision</h2></div>
                <div class="card-body fgrid">
                    <div class="form-group"><label>Interchangeability ensured?</label><select class="form-control" wire:model="interchangeable"><option value="">Choose</option><option value="1">Yes</option><option value="0">No</option></select></div>
                    <div class="form-group"><label>Reason (if rejected)</label><select class="form-control" wire:model="reason"><option value="">Choose</option>@foreach ($reasons as $k => $r)<option value="{{ $k }}">{{ $r }}</option>@endforeach</select></div>
                    <div class="form-group" style="align-self:end"><div class="toolbar"><button type="button" class="btn btn-primary" wire:click="accept"><i class="fa-solid fa-check"></i> Accept</button><button type="button" class="btn btn-outline" wire:click="reject"><i class="fa-solid fa-xmark"></i> Reject</button></div></div>
                </div>
            </div>
        @endcan
    @elseif ($status === 'rejected')
        <div class="alert alert-danger"><i class="fa-solid fa-xmark"></i> Rejected by {{ $e->decided_by_code }} on {{ $date($e->rejected_on) }}: {{ $reasons[$e->rejection_reason] ?? '' }}</div>
    @endif

    @if (! in_array($status, ['requested', 'rejected'], true))
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-file-pen"></i>Engineering change order</h2>
                <span class="muted">Accepted by {{ $e->decided_by_code }} on {{ $date($e->accepted_on) }} &middot; interchangeability ensured: {{ $yesNo($e->interchangeable) }}</span></div>
            <div class="card-body">
                @if ($e->returned_at && $status === 'draft')<div class="alert alert-danger"><i class="fa-solid fa-rotate-left"></i> Returned for correction by {{ $e->returned_by_code }} on {{ $date($e->returned_at) }}.</div>@endif
                <div class="form-group"><label>Change description *</label><textarea class="form-control" rows="2" maxlength="500" wire:model="eco.change_text" @disabled(! $editable)></textarea>@error('eco.change_text')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="fgrid">
                    <div class="form-group"><label>Change category *</label><select class="form-control" wire:model="eco.change_category" @disabled(! $editable)><option value="">Choose</option>@foreach ($categories as $k => $c)<option value="{{ $k }}">{{ $c }}</option>@endforeach</select>@error('eco.change_category')<span class="error">{{ $message }}</span>@enderror</div>
                    @foreach (['customer_approval' => 'Customer approval required *', 'impact_supplied' => 'Impact on supplied parts *', 'impact_top_part' => 'Impact on top part'] as $f => $label)
                        <div class="form-group"><label>{{ $label }}</label><select class="form-control" wire:model="eco.{{ $f }}" @disabled(! $editable)><option value="">Choose</option><option value="1">Yes</option><option value="0">No</option></select>@error("eco.{$f}")<span class="error">{{ $message }}</span>@enderror</div>
                    @endforeach
                    @foreach (['inventory_value' => 'Original inventory value', 'rework_cost' => 'Additional rework cost', 'scrap_value' => 'Scrap value'] as $f => $label)
                        <div class="form-group"><label>{{ $label }}</label><input type="number" step="0.01" min="0" class="form-control" wire:model="eco.{{ $f }}" @disabled(! $editable)></div>
                    @endforeach
                </div>
            </div>
            <div class="table-wrap"><table class="list">
                <thead><tr><th>Code governed by {{ $e->doc_no }}</th><th>Description</th><th>Shipped part to recall</th></tr></thead>
                <tbody>
                @forelse ($codes as $c)
                    <tr wire:key="c-{{ $c->code }}"><td class="strong">{{ $c->code }}</td><td>{{ \Illuminate\Support\Str::limit((string) $c->description, 80) }}</td>
                        <td><input type="checkbox" wire:model="recall.{{ $c->code }}" @disabled(! $editable) aria-label="Recall {{ $c->code }}"></td></tr>
                @empty
                    <tr><td colspan="3"><div class="empty-state">No part or material code refers to this document.</div></td></tr>
                @endforelse
                </tbody>
            </table></div>
            @if ($editable)@can('bom.eco.raise')<div class="card-footer"><button type="button" class="btn btn-primary" wire:click="saveEco"><i class="fa-solid fa-floppy-disk"></i> Save ECO</button></div>@endcan @endif
        </div>

        @if ($e->approved_at || $e->short_closed_at)
            <div class="card"><div class="card-body">
                @if ($e->approved_at)<p>Approved by {{ $e->approved_by_code }} on {{ $date($e->approved_at) }}@if ($e->new_issue_no) &middot; {{ $e->doc_no }} is now at issue {{ $e->new_issue_no }} @endif</p>@endif
                @if ($e->short_closed_at)<p>Short-closed by {{ $e->short_closed_by_code }} on {{ $date($e->short_closed_at) }}</p>@endif
                @if ($e->verified_at)<p>Verified by {{ $e->verified_by_code }} on {{ $date($e->verified_at) }} &middot; implemented: {{ $yesNo($e->implemented) }} &middot; {{ $e->verification_remarks }}</p>@endif
            </div></div>
        @endif
        @if ($status === 'approved')
            @can('bom.eco.approve')
                <div class="card">
                    <div class="card-header"><h2><i class="fa-solid fa-clipboard-check"></i>Verification</h2></div>
                    <div class="card-body fgrid">
                        <div class="form-group" style="grid-column:span 2"><label>Verification remarks *</label><input type="text" class="form-control" maxlength="300" wire:model="verify.remarks">@error('verify.remarks')<span class="error">{{ $message }}</span>@enderror</div>
                        <div class="form-group"><label>Implemented? *</label><select class="form-control" wire:model="verify.implemented"><option value="">Choose</option><option value="1">Yes</option><option value="0">No</option></select>@error('verify.implemented')<span class="error">{{ $message }}</span>@enderror</div>
                        <div class="form-group" style="align-self:end"><button type="button" class="btn btn-primary" wire:click="saveVerification">Save verification</button></div>
                    </div>
                </div>
            @endcan
        @endif

        @if ($e->eco_at)
            <div class="card">
                <div class="card-header"><h2><i class="fa-solid fa-boxes-stacked"></i>Change management</h2>
                    <span class="muted">@if ($e->cm_approved_at) Approved by {{ $e->cm_approved_by_code }} on {{ $date($e->cm_approved_at) }} @elseif ($e->cm_issued) For approval @elseif ($e->cm_by_code) Saved by {{ $e->cm_by_code }} @else What to do with these parts already in the pipeline @endif</span></div>
                @if ($pipeline->isNotEmpty())
                    <div class="table-wrap"><table class="list">
                        <thead><tr><th>Part number</th>@foreach ($stages as $s => $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>@foreach ($pipeline as $r)
                            <tr wire:key="p-{{ $r['part_number'] }}"><td class="strong">{{ $r['part_number'] }}<br><span class="muted">{{ \Illuminate\Support\Str::limit((string) $r['description'], 40) }}</span></td>
                                @foreach ($stages as $s => $label)
                                    <td>@if ($r[$s] > 0){{ $qty($r[$s]) }}
                                        <select class="form-control" wire:model="cm.{{ $r['part_number'] }}.{{ $s }}" aria-label="{{ $label }} action for {{ $r['part_number'] }}"><option value="">Action</option>@foreach ($actions[$s] as $k => $a)<option value="{{ $k }}">{{ $a }}</option>@endforeach</select>
                                        @error("cm.{$r['part_number']}.{$s}")<span class="error">{{ $message }}</span>@enderror @else <span class="muted">0</span> @endif</td>
                                @endforeach
                            </tr>
                        @endforeach</tbody>
                    </table></div>
                    @can('bom.eco.raise')<div class="card-footer"><div class="toolbar"><button type="button" class="btn btn-outline" wire:click="saveDispositions">Save actions</button>@if ($e->cm_by_code)<button type="button" class="btn btn-primary" wire:click="issueDispositions">Issue for approval</button>@endif</div></div>@endcan
                @elseif ($dispositions->isNotEmpty())
                    <div class="table-wrap"><table class="list">
                        <thead><tr><th>Part number</th>@foreach ($stages as $s => $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>@foreach ($dispositions as $d)
                            <tr><td class="strong">{{ $d->part_number }}</td>@foreach ($stages as $s => $label)<td>@if ((float) $d->{"{$s}_qty"} > 0){{ $qty($d->{"{$s}_qty"}) }} &middot; {{ $allActions[$d->{"{$s}_action"}] ?? '' }} @endif</td>@endforeach</tr>
                        @endforeach</tbody>
                    </table></div>
                    @if ($e->cm_issued && ! $e->cm_approved_at)@can('bom.eco.approve')<div class="card-footer"><div class="toolbar"><button type="button" class="btn btn-primary" wire:click="approveDispositions">Approve actions</button><button type="button" class="btn btn-outline" wire:click="returnDispositions">Return</button></div></div>@endcan @endif
                @else
                    <div class="card-body"><div class="empty-state">None of the parts made from these codes is under order, under inspection, in stock or in work.</div></div>
                @endif
            </div>
        @endif
    @endif
</div>

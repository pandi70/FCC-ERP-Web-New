<div>
    @if ($notice)
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>
    @endif
    @error('stage') <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div> @enderror
    <div class="card">
        <div class="card-header">
            <div class="toolbar">
                @foreach (['new' => ['New', 'fa-plus'], 'view' => ['View', 'fa-eye'], 'modify' => ['Modify', 'fa-pen-to-square']] as $key => [$label, $icon])
                    <button type="button" class="btn btn-sm {{ $mode === $key ? 'btn-primary' : 'btn-outline' }}" wire:click="$set('mode', '{{ $key }}')"><i class="fa-solid {{ $icon }}"></i> {{ $label }}</button>
                @endforeach
            </div>
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="form-control" wire:model.live.debounce.300ms="search" placeholder="WO number, customer, LOI / PO number, project">
            </div>
        </div>
        <div class="card-body" style="padding:8px 16px">
            <span class="muted">
                @if ($mode === 'new') Work orders whose contract review is not started. <span class="badge badge-red">Red</span> = waiting more than {{ $alertDays }} days.
                @elseif ($mode === 'view') Draft, completed and approved reviews. <span class="badge badge-red">Red</span> = draft.
                @else Draft and released reviews. <span class="badge badge-red">Red</span> = draft, <span class="badge badge-green">green</span> = released (amend).
                @endif
            </span>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>WO no</th><th>WO date</th><th>Customer</th><th>LOI / PO</th><th class="num">Valve / spare</th><th>CR status</th><th class="num">Actions</th></tr></thead>
                <tbody>
                @forelse ($orders as $wo)
                    @php
                        $cr = $wo->contractReview;
                        $isDraft = $cr && $cr->stage === 'draft';
                        $late = $mode === 'new' && $wo->wo_date->lt(now()->subDays($alertDays)->startOfDay());
                        $bg = ($isDraft && $mode !== 'new') || $late ? '#fef2f2' : ($mode === 'modify' && $cr?->stage === 'approved' ? '#f0fdf4' : null);
                    @endphp
                    <tr wire:key="crl-{{ $wo->id }}" wire:click="select({{ $wo->id }})" style="cursor:pointer;{{ $bg ? 'background:'.$bg : '' }}{{ $selectedId === $wo->id ? ';outline:2px solid var(--sidebar-accent)' : '' }}">
                        <td class="strong">{{ $wo->wo_no }}</td>
                        <td>{{ $wo->wo_date->format('d-m-Y') }}</td>
                        <td>{{ $wo->customer->company_name }}</td>
                        <td>{{ $wo->loi_no }} / {{ $wo->customer_po_no }}</td>
                        <td class="num">{{ $wo->valve_qty }} / {{ $wo->spare_qty }}</td>
                        <td><small>{{ $wo->stage() }}</small>@if ($cr?->rework) <span class="badge badge-red">Rework</span>@endif</td>
                        <td class="num" style="white-space:nowrap" wire:click.stop>
                            @if ($mode === 'new')
                                @can('sales.croe.update')
                                    <button type="button" class="btn btn-sm btn-accent" wire:click="start({{ $wo->id }})"><i class="fa-solid fa-play"></i> Start CR</button>
                                @endcan
                            @elseif ($mode === 'view')
                                <a href="{{ route('sales.croe.show', ['workOrder' => $wo, 'mode' => 'view']) }}" class="btn btn-sm btn-outline"><i class="fa-solid fa-eye"></i> View</a>
                                @if (\Modules\Sales\Services\ContractReviewDocuments::available($cr))
                                    <button type="button" class="btn btn-sm btn-primary" x-data @click="$dispatch('cr-download', { url: '{{ route('sales.croe.documents', $wo) }}', wo: '{{ $wo->wo_no }}' })"><i class="fa-solid fa-download"></i> Download</button>
                                @endif
                            @else
                                <a href="{{ route('sales.croe.show', $wo) }}" class="btn btn-sm btn-edit"><i class="fa-solid fa-pen-to-square"></i> {{ $cr->stage === 'approved' ? 'Amend' : 'Modify' }}</a>
                                @if ($isDraft)
                                    @can('sales.croe.update')
                                        <button type="button" class="btn btn-sm btn-danger" wire:click="clearDraft({{ $wo->id }})"
                                                wire:confirm="{{ $cr->issue_no ? 'Throw away the changes and go back to approved issue '.$cr->issue_no.'?' : 'Remove this draft contract review and its serial numbers?' }}">Clear draft</button>
                                    @endcan
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="fa-solid fa-file-contract"></i>Nothing here.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())
            <div class="pager">{{ $orders->links('partials.pager') }}</div>
        @endif
    </div>

    @include('sales::livewire.partials.cr-download')

    @if ($selected?->contractReview)
        @php($cr = $selected->contractReview)
        <div class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-folder-open"></i>{{ $selected->wo_no }} &middot; {{ $panel === 'documents' ? 'Document control' : 'Revision history' }}</h2>
                <div class="toolbar">
                    <button type="button" class="btn btn-sm btn-outline" wire:click="$set('panel', 'documents')" @disabled($panel === 'documents')><i class="fa-solid fa-chevron-left"></i> Document control</button>
                    <button type="button" class="btn btn-sm btn-outline" wire:click="$set('panel', 'revisions')" @disabled($panel === 'revisions')>Revision history <i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>
            <div class="table-wrap">
                @if ($panel === 'documents')
                    <table class="list">
                        <thead><tr><th>Document</th><th>Originator</th><th>Doc ref no</th><th>Issue</th><th>Issue date</th><th>Customer level</th><th>CR issue</th><th>Active</th></tr></thead>
                        <tbody>
                        @forelse ($cr->documents as $d)
                            <tr><td>{{ $docDescs[$d->doc_desc_id] ?? '—' }}</td><td>{{ $originators[$d->originator_id] ?? '—' }}</td><td>{{ $d->doc_ref_no }}</td><td>{{ $d->issue_no }}</td>
                                <td>{{ $d->issue_date?->format('d-m-Y') }}</td><td>{{ $d->customer_level }}</td><td>{{ $d->rel_cr_issue ?? 'draft' }}</td><td>{{ $d->active ? 'Yes' : 'No' }}</td></tr>
                        @empty
                            <tr><td colspan="8" class="muted" style="text-align:center;padding:20px">No reference documents.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                @else
                    <table class="list">
                        <thead><tr><th>Issue</th><th>Issue date</th><th>Description of change</th><th>Clauses</th><th>Prepared by</th><th>Approved by</th></tr></thead>
                        <tbody>
                        @forelse ($cr->revisions as $r)
                            <tr><td class="strong">{{ $r->issue_no }}</td><td>{{ $r->issue_date->format('d-m-Y') }}</td><td>{{ $r->description }}</td><td>{{ $r->clauses }}</td>
                                <td>{{ $r->preparedBy?->name }}</td><td>{{ $r->approvedBy?->name }} <small class="muted">{{ $r->approved_at->format('d-m-Y H:i') }}</small></td></tr>
                        @empty
                            <tr><td colspan="6" class="muted" style="text-align:center;padding:20px">Not approved yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    @endif
</div>

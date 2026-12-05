@php
    $badge = ['requested' => 'badge-yellow', 'rejected' => 'badge-red', 'accepted' => 'badge-blue', 'draft' => 'badge-blue', 'approval' => 'badge-yellow', 'approved' => 'badge-green', 'short_closed' => 'badge-gray', 'verified' => 'badge-green'];
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
@endphp
<div x-data="{ open: false }" @keydown.escape.window="open = false">
    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-code-compare"></i>Engineering changes ({{ number_format($rows->total()) }})</h2>
            <div class="toolbar">
                <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="ECO, document, part, text" wire:model.live.debounce.400ms="search"></div>
                <select class="form-control" wire:model.live="status" aria-label="Status">
                    <option value="">All</option><option value="requested">Request raised</option><option value="open">Accepted, ECO open</option><option value="approval">For approval</option>
                    <option value="approved">Approved</option><option value="rejected">Rejected</option><option value="short_closed">Short-closed</option>
                </select>
                @can('bom.eco.raise')<button type="button" class="btn btn-accent" @click="open = true"><i class="fa-solid fa-plus"></i> New ECR</button>@endcan
            </div>
        </div>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>ECO no</th><th>Date</th><th>Document type</th><th>Document</th><th class="num">Issue</th><th>Part / material code</th><th>Change</th><th>Raised by</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($rows as $e)
                    @php($st = \Modules\Bom\Services\EcoService::status($e))
                    <tr wire:key="e{{ $e->id }}">
                        <td class="strong"><a href="{{ route('bom.ecos.show', $e->eco_no) }}">{{ $e->eco_no }}</a></td><td>{{ $date($e->requested_on) }}</td><td>{{ $docTypes[$e->doc_type][0] ?? '' }}</td>
                        <td>{{ $e->doc_no }}</td><td class="num">{{ $e->new_issue_no ? $e->issue_no.' → '.$e->new_issue_no : $e->issue_no }}</td><td>{{ $e->part_reference }}</td>
                        <td>{{ \Illuminate\Support\Str::limit((string) ($e->change_text ?: $e->request_text), 70) }}</td><td>{{ $e->requested_by_code }}</td>
                        <td><span class="badge {{ $badge[$st] ?? 'badge-gray' }}">{{ $statuses[$st] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-code-compare"></i>No engineering changes found.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pager">{{ $rows->links() }}</div>
    </div>

    <div class="modal-backdrop" x-show="open" x-cloak x-transition.opacity @click.self="open = false">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="ecr-title">
            <div class="modal-header"><h2 id="ecr-title"><i class="fa-solid fa-code-compare"></i> Engineering Change Request</h2><button type="button" class="modal-close" @click="open = false" aria-label="Close"><i class="fa-solid fa-xmark"></i></button></div>
            <div class="modal-body">
                <div class="fgrid">
                    <div class="form-group"><label>ECO type *</label><select class="form-control" wire:model="request.eco_type">@foreach ($types as $k => $t)<option value="{{ $k }}">{{ $k }} - {{ $t }}</option>@endforeach</select>@error('request.eco_type')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Document type *</label><select class="form-control" wire:model.live="request.doc_type"><option value="">Choose</option>@foreach ($docTypes as $k => $t)<option value="{{ $k }}">{{ $k }} - {{ $t[0] }}</option>@endforeach</select>@error('request.doc_type')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Document number *</label><input type="text" class="form-control" maxlength="60" wire:model="request.doc_no">@error('request.doc_no')<span class="error">{{ $message }}</span>@enderror</div>
                    @if (in_array((int) $request['doc_type'], [2, 3], true))
                        <div class="form-group"><label>{{ (int) $request['doc_type'] === 2 ? 'Part code' : 'Material code' }} *</label><input type="text" class="form-control" maxlength="60" wire:model="request.part_reference">@error('request.part_reference')<span class="error">{{ $message }}</span>@enderror</div>
                    @endif
                </div>
                <div class="form-group"><label>Change description *</label><textarea class="form-control" rows="3" maxlength="500" wire:model="request.request_text"></textarea>@error('request.request_text')<span class="error">{{ $message }}</span>@enderror</div>
            </div>
            <div class="modal-footer"><span style="flex:1"></span><button type="button" class="btn btn-outline" @click="open = false">Cancel</button><button type="button" class="btn btn-primary" wire:click="raise">Raise request</button></div>
        </div>
    </div>
</div>

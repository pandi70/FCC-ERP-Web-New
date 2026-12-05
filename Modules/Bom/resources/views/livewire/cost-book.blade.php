@php
    $money = fn ($v) => $v === null ? '' : number_format((float) $v, 2);
@endphp
<div>
    @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif

    @if ($showForm)
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-pen-to-square"></i>{{ $editing ? 'Change standard cost' : 'New standard cost' }}</h2></div>
            <div class="card-body">
                @error('cost')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                <div class="fgrid">
                    @foreach ($keys as $k => $label)
                        <div class="form-group"><label>{{ $label }}{{ in_array($k, ['valve_size', 'rating'], true) ? ' *' : '' }}</label><input type="text" class="form-control" maxlength="30" wire:model="cost.{{ $k }}">@error("cost.{$k}")<span class="error">{{ $message }}</span>@enderror</div>
                    @endforeach
                    @foreach ($materials as $m => $label)
                        <div class="form-group"><label>Cost, {{ $label }} body</label><input type="number" step="any" min="0" class="form-control" wire:model="cost.cost_{{ $m }}">@error("cost.cost_{$m}")<span class="error">{{ $message }}</span>@enderror</div>
                    @endforeach
                </div>
                <div class="toolbar"><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save</button><button type="button" class="btn btn-outline" wire:click="cancel">Cancel</button>
                    @if ($editing)<button type="button" class="btn btn-outline" style="margin-left:auto" wire:click="delete({{ $editing }})" wire:confirm="Remove this standard cost?"><i class="fa-solid fa-trash"></i> Remove</button>@endif</div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-indian-rupee-sign"></i>Standard cost book ({{ $rows->count() }})</h2>
            <div class="toolbar">
                <select class="form-control" wire:model.live="size"><option value="">All sizes</option>@foreach ($sizes as $s)<option value="{{ $s }}">{{ $s }}"</option>@endforeach</select>
                <select class="form-control" wire:model.live="rating"><option value="">All classes</option>@foreach ($ratings as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach</select>
                @can('bom.cost.edit')<button type="button" class="btn btn-primary btn-sm" wire:click="create"><i class="fa-solid fa-plus"></i> New</button>@endcan
            </div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr>@foreach ($keys as $label)<th>{{ $label }}</th>@endforeach @foreach ($materials as $label)<th class="num">{{ $label }}</th>@endforeach<th>Updated</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr wire:key="c{{ $r->id }}">
                    @foreach ($keys as $k => $label)<td>{{ $r->$k }}</td>@endforeach
                    @foreach ($materials as $m => $label)<td class="num">{{ $money($r->{"cost_{$m}"}) }}</td>@endforeach
                    <td class="muted">{{ $r->updated_by_code ?? $r->created_by_code }} {{ \Illuminate\Support\Carbon::parse($r->updated_at)->format('d-m-Y') }}</td>
                    <td>@can('bom.cost.edit')<button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $r->id }})" title="Change"><i class="fa-solid fa-pen-to-square"></i></button>@endcan</td>
                </tr>
            @empty
                <tr><td colspan="{{ count($keys) + count($materials) + 2 }}"><div class="empty-state"><i class="fa-solid fa-indian-rupee-sign"></i>No standard costs found.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
</div>

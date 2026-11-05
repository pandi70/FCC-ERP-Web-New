<tr wire:key="edit-row" style="background:#fffdf0">
    <td class="num">
        @if ($isNew)
            <input type="number" class="form-control" wire:model="row.legacy_id" style="width:90px">
        @else
            {{ $row['legacy_id'] }}
        @endif
        @error('row.legacy_id') <span class="error">{{ $message }}</span> @enderror
    </td>
    <td>
        <input type="text" class="form-control" wire:model="row.name" placeholder="Name">
        @error('row.name') <span class="error">{{ $message }}</span> @enderror
    </td>
    @foreach ($fields as $field => $label)
        <td>
            <input type="text" class="form-control" wire:model="row.meta.{{ $field }}" placeholder="{{ $label }}">
            @error('row.meta.'.$field) <span class="error">{{ $message }}</span> @enderror
        </td>
    @endforeach
    <td class="num">
        <input type="number" class="form-control" wire:model="row.sort_order" style="width:80px">
        @error('row.sort_order') <span class="error">{{ $message }}</span> @enderror
    </td>
    <td><label class="form-check"><input type="checkbox" wire:model="row.is_active"> Active</label></td>
    <td class="num" style="white-space:nowrap">
        <button type="button" class="btn btn-primary btn-sm" wire:click="save"><i class="fa-solid fa-check"></i> Save</button>
        <button type="button" class="btn btn-outline btn-sm" wire:click="cancel">Cancel</button>
    </td>
</tr>

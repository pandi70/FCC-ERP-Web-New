{{-- Labelled dropdown. Params: model (wire:model path), label, options (id => name), required (bool) --}}
<div class="form-group">
    <label class="form-label">{{ $label }}{{ ($required ?? false) ? ' *' : '' }}</label>
    <select class="form-control" wire:model="{{ $model }}">
        <option value="">—</option>
        @foreach ($options as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
    </select>
    @error($model) <span class="error">{{ $message }}</span> @enderror
</div>

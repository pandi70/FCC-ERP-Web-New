{{-- "Modified in this issue" tick for a CR section (CROECaption). Params: code, sections --}}
<label class="form-check" style="background:#fff7ed;border:1px solid #fed7aa;border-radius:6px;padding:3px 8px;margin:0 0 10px">
    <input type="checkbox" wire:model.live="changedSections" value="{{ $code }}">
    <span><strong>{{ $code }}</strong> {{ $sections[$code] }} &mdash; modified in this issue</span>
</label>

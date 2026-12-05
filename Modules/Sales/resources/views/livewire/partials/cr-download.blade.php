{{-- Contract review documents: choose which to download. Opens them in one print page; "Save as PDF" downloads them. --}}
@php($crDocs = \Modules\Sales\Services\ContractReviewDocuments::DOCUMENTS)
<div x-data="{ open: false, url: '', wo: '', picked: @js(array_keys($crDocs)), all: @js(array_keys($crDocs)),
        go(keys) { const q = keys.map(k => 'docs[]=' + k).join('&'); window.open(this.url + '?print=1&' + q, '_blank'); } }"
     @cr-download.window="open = true; url = $event.detail.url; wo = $event.detail.wo; picked = [...all]"
     x-show="open" x-cloak @keydown.escape.window="open = false"
     style="position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:1000;display:flex;align-items:center;justify-content:center" wire:ignore>
    <div class="card" style="width:520px;max-width:94vw;margin:0" @click.outside="open = false">
        <div class="card-header"><h2><i class="fa-solid fa-download"></i>Download reports &middot; <span x-text="wo"></span></h2>
            <button type="button" class="btn btn-sm btn-outline" @click="open = false" title="Close"><i class="fa-solid fa-xmark"></i></button></div>
        <div class="card-body">
            <label class="form-check" style="font-weight:600;border-bottom:1px solid #e2e8f0;padding-bottom:6px;margin-bottom:6px">
                <input type="checkbox" :checked="picked.length === all.length" @change="picked = $event.target.checked ? [...all] : []"> <span>Select all</span></label>
            @foreach ($crDocs as $key => $label)
                <div style="display:flex;align-items:center;justify-content:space-between;padding:3px 0">
                    <label class="form-check"><input type="checkbox" value="{{ $key }}" x-model="picked"> <span>{{ $label }}</span></label>
                    <button type="button" class="btn btn-sm btn-outline" title="Download only this one" @click="go(['{{ $key }}'])"><i class="fa-solid fa-file-arrow-down"></i></button>
                </div>
            @endforeach
            <div class="toolbar" style="margin-top:12px;justify-content:flex-end">
                <span class="muted" style="margin-right:auto" x-text="picked.length + ' selected'"></span>
                <button type="button" class="btn btn-outline" @click="go(all)"><i class="fa-solid fa-layer-group"></i> Download all</button>
                <button type="button" class="btn btn-primary" :disabled="picked.length === 0" @click="go(all.filter(k => picked.includes(k)))"><i class="fa-solid fa-download"></i> Download selected</button>
            </div>
        </div>
    </div>
</div>

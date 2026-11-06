{{-- Part type-ahead: a text box listing the part numbers that match what is typed (see public/js/fcc.js "combo"). --}}
<div class="combo" x-data="combo(@js(['value' => $value, 'search' => 'searchParts', 'by' => $by, 'model' => $model, 'free' => $free, 'show' => $show]))"
     @scroll.window="open = false" @click.outside="open = false">
    <input type="text" class="form-control" x-ref="inp" x-model="q" placeholder="{{ $placeholder }}" autocomplete="off"
           @input="input()" @focus="if (q.trim().length >= 2 && ! searched) search()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
           @keydown.enter="enter($event)" @keydown.escape="open = false" @blur="leave()">
    <i class="fa-solid combo-icon" :class="busy ? 'fa-spinner fa-spin' : 'fa-magnifying-glass'"></i>
    <template x-teleport="body">
        <ul class="combo-list" x-show="open" x-cloak :style="st" x-ref="list">
            <template x-for="(it, k) in items" :key="it.value">
                <li :class="{ hi: k === hi }" @mousedown.prevent="pick(it)" @mouseenter="hi = k">
                    <span class="cv" x-text="it.value"></span>
                    <span class="cl" x-text="it.label"></span>
                    <span class="cm" x-show="it.meta" x-text="it.meta"></span>
                </li>
            </template>
            <li class="none" x-show="! items.length">{{ $none ?? 'No '.($by === 'description' ? 'description' : 'part number').' matches for this PO for.' }}</li>
        </ul>
    </template>
</div>

/* FCC ERP shared Alpine helpers (Alpine comes with Livewire). */
document.addEventListener('alpine:init', () => {
    /**
     * Type-ahead text box: the user types, matching values from a Livewire #[Json] method are listed
     * under the box (arrow keys / Enter / mouse to pick). Options:
     *   value  - starting text            search - Livewire method name   by - passed to the method
     *   model  - Livewire property set on pick (and on leaving the box when free is true)
     *   free   - typed text without picking is kept as the value
     *   show   - which item field fills the box after a pick: 'value' or 'label'
     */
    Alpine.data('combo', (o) => ({
        q: o.value ?? '', open: false, items: [], hi: -1, st: '', busy: false, timer: null, searched: false,
        input() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.search(), 250);
        },
        async search() {
            const term = this.q.trim();
            if (term.length < 2) { this.items = []; this.open = false; return; }
            this.busy = true;
            try { this.items = await this.$wire[o.search](term, o.by ?? 'number'); } finally { this.busy = false; }
            this.searched = true;
            this.hi = this.items.length ? 0 : -1;
            this.place();
            this.open = true;
        },
        // Fixed position so the list is not clipped by a scrolling table
        place() {
            // The page is scaled (--app-zoom): screen positions are divided back into the page's own size
            const z = parseFloat(getComputedStyle(document.documentElement).zoom) || 1;
            const r = this.$refs.inp.getBoundingClientRect();
            this.st = `top:${r.bottom / z + 3}px;left:${r.left / z}px;min-width:${Math.max(r.width / z, 380)}px`;
        },
        move(d) {
            if (!this.open) { this.search(); return; }
            if (!this.items.length) return;
            this.hi = (this.hi + d + this.items.length) % this.items.length;
            this.$nextTick(() => this.$refs.list?.children[this.hi]?.scrollIntoView({ block: 'nearest' }));
        },
        enter(e) {
            if (this.open && this.items[this.hi]) { e.preventDefault(); this.pick(this.items[this.hi]); }
        },
        pick(it) {
            this.q = it[o.show ?? 'value'];
            this.open = false;
            this.$wire.set(o.model, it.value);
        },
        leave() {
            this.open = false;
            if (o.free && this.q.trim() !== (o.value ?? '')) this.$wire.set(o.model, this.q.trim());
        },
    }));
});

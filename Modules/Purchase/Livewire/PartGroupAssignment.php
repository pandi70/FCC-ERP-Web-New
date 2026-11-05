<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Purchase\Models\Supplier;

/**
 * Part group assignment (desktop Partgroupasmnt): the part groups / sub groups a supplier supplies
 * (Vendorgroupmaster) and the group / sub group of each part code (PartMaster).
 */
class PartGroupAssignment extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = 'suppliers';

    #[Url]
    public string $supplierId = '';

    #[Url(as: 'q')]
    public string $search = '';

    public string $group = '';

    public string $subGroup = '';

    /** @var array<int, array{group: string, sub: string}> part code row id => selection */
    public array $parts = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('purchase.suppliers.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'supplierId'], true)) {
            $this->resetPage();
            $this->parts = [];
        }
        if ($property === 'group') {
            $this->subGroup = '';
        }
    }

    public function addGroup(): void
    {
        Gate::authorize('purchase.suppliers.manage');
        $this->validate(['supplierId' => ['required', 'exists:pur_suppliers,id'], 'group' => ['required', 'string'], 'subGroup' => ['required', 'string']],
            [], ['supplierId' => 'supplier', 'subGroup' => 'part sub group']);
        DB::table('pur_supplier_groups')->insertOrIgnore(['supplier_id' => (int) $this->supplierId, 'group_code' => $this->group, 'sub_group_code' => $this->subGroup,
            'created_at' => now(), 'updated_at' => now()]);
        $this->notice = 'Part group assigned to the supplier.';
    }

    public function removeGroup(int $id): void
    {
        Gate::authorize('purchase.suppliers.manage');
        DB::table('pur_supplier_groups')->where('id', $id)->delete();
        $this->notice = 'Part group removed from the supplier.';
    }

    /** Desktop "Update": group / sub group of the part codes changed on this page. */
    public function saveParts(): void
    {
        Gate::authorize('purchase.suppliers.manage');
        $by = auth()->user()->empcode ?: auth()->user()->username;
        $codes = DB::table('bom_part_codes')->whereIn('id', array_keys($this->parts))->pluck('part_code', 'id');
        foreach ($this->parts as $id => $sel) {
            if (! isset($codes[$id])) {
                continue;
            }
            DB::table('pur_part_code_groups')->updateOrInsert(['part_code' => $codes[$id]], [
                // codes can be "0": test for empty text, not for false
                'group_code' => ($sel['group'] ?? '') === '' ? null : $sel['group'], 'sub_group_code' => ($sel['sub'] ?? '') === '' ? null : $sel['sub'], 'updated_by_code' => $by, 'updated_at' => now(), 'created_at' => now(),
            ]);
        }
        $this->notice = count($this->parts).' part code(s) updated.';
        $this->parts = [];
    }

    public function render(): View
    {
        // Codes are numbers kept as text: natural order (1, 2 ... 10)
        $groups = DB::table('pur_part_groups')->get(['code', 'description'])->sortBy('code', SORT_NATURAL)->pluck('description', 'code')->all();
        $subs = DB::table('pur_part_sub_groups')->get(['group_code', 'code', 'description'])->sortBy('code', SORT_NATURAL)
            ->groupBy('group_code')->map(fn ($g) => $g->pluck('description', 'code')->all())->all();
        $data = ['groups' => $groups, 'subs' => $subs];

        if ($this->tab === 'suppliers') {
            $data['suppliers'] = Supplier::query()->orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all();
            $data['assigned'] = $this->supplierId === '' ? collect() : DB::table('pur_supplier_groups')->where('supplier_id', (int) $this->supplierId)
                ->orderBy('group_code')->orderBy('sub_group_code')->get();
            // Suppliers of a group / sub group (desktop "Supplier details" view)
            $data['bySub'] = $this->group !== '' && $this->subGroup !== '' ? DB::table('pur_supplier_groups')->join('pur_suppliers', 'pur_suppliers.id', '=', 'pur_supplier_groups.supplier_id')
                ->where(['group_code' => $this->group, 'sub_group_code' => $this->subGroup])->orderBy('pur_suppliers.name')->get(['pur_suppliers.code', 'pur_suppliers.name']) : collect();
        } else {
            $term = trim($this->search);
            $data['rows'] = DB::table('bom_part_codes')->leftJoin('pur_part_code_groups', 'pur_part_code_groups.part_code', '=', 'bom_part_codes.part_code')
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('bom_part_codes.part_code', 'like', "%{$term}%")->orWhere('bom_part_codes.description', 'like', "%{$term}%")))
                ->when($this->group !== '', fn ($q) => $q->where('pur_part_code_groups.group_code', $this->group))
                ->orderBy('bom_part_codes.part_code')
                ->select('bom_part_codes.id', 'bom_part_codes.part_code', 'bom_part_codes.description', 'pur_part_code_groups.group_code', 'pur_part_code_groups.sub_group_code')
                ->paginate(50);
            foreach ($data['rows'] as $r) {
                $this->parts[$r->id] ??= ['group' => (string) $r->group_code, 'sub' => (string) $r->sub_group_code];
            }
        }

        return view('purchase::livewire.part-group-assignment', $data);
    }
}

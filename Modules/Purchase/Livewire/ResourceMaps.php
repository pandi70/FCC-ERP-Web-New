<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Resource part mapping (desktop Respartmap, Rescastpartmap): a resource part code and the component part codes it serves. */
class ResourceMaps extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public string $resource = '';

    public string $component = '';

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('purchase.suppliers.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function add(): void
    {
        Gate::authorize('purchase.suppliers.manage');
        $this->validate([
            'resource' => ['required', 'string', 'max:30', Rule::exists('bom_part_codes', 'part_code')->where('kind', 'R')],
            'component' => ['required', 'string', 'max:30', 'exists:bom_part_codes,part_code',
                Rule::unique('pur_resource_maps', 'component_part_code')->where('resource_part_code', $this->resource)],
        ], ['resource.exists' => 'Not a resource part code.', 'component.exists' => 'Not in the part code master.', 'component.unique' => 'Already mapped to this resource part code.'],
            ['resource' => 'resource part code', 'component' => 'component part code']);
        DB::table('pur_resource_maps')->insert(['resource_part_code' => trim($this->resource), 'component_part_code' => trim($this->component),
            'created_by_code' => auth()->user()->empcode ?: auth()->user()->username, 'created_at' => now(), 'updated_at' => now()]);
        $this->notice = "{$this->component} mapped to {$this->resource}.";
        $this->component = '';
    }

    public function remove(int $id): void
    {
        Gate::authorize('purchase.suppliers.manage');
        DB::table('pur_resource_maps')->where('id', $id)->delete();
        $this->notice = 'Mapping removed.';
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = DB::table('pur_resource_maps')
            ->leftJoin('bom_part_codes as r', 'r.part_code', '=', 'pur_resource_maps.resource_part_code')
            ->leftJoin('bom_part_codes as c', 'c.part_code', '=', 'pur_resource_maps.component_part_code')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('pur_resource_maps.resource_part_code', 'like', "%{$term}%")
                ->orWhere('pur_resource_maps.component_part_code', 'like', "%{$term}%")->orWhere('r.description', 'like', "%{$term}%")))
            ->orderBy('pur_resource_maps.resource_part_code')->orderBy('pur_resource_maps.component_part_code')
            ->select('pur_resource_maps.*', 'r.description as resource_description', 'c.description as component_description')->paginate(50);

        return view('purchase::livewire.resource-maps', ['rows' => $rows]);
    }
}

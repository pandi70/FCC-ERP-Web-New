<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Bom\Support\BomMasters;

/** List and search of one BOM master (desktop menu View: Part Code, Matl Code, Part Number ...). */
class MasterList extends Component
{
    use WithPagination;

    #[Locked]
    public string $master;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $list = '';

    public function mount(string $master): void
    {
        Gate::authorize('bom.masters.view');
        abort_unless(BomMasters::exists($master), 404);
        $this->master = $master;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'list'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $def = BomMasters::definition($this->master);
        $query = DB::table($def['table'])->where($def['filter'] ?? []);
        $term = trim($this->search);
        if ($term !== '') {
            $query->where(function ($q) use ($def, $term) {
                foreach ($def['search'] as $column) {
                    $q->orWhere($column, 'like', '%'.addcslashes($term, '%_\\').'%');
                }
            });
        }
        if ($this->master === 'reference' && $this->list !== '') {
            $query->where('list', $this->list);
        }

        $counts = [];
        if ($def['approval'] ?? false) {
            $counts = DB::table($def['table'])->where($def['filter'] ?? [])->select('approval_status', DB::raw('count(*) as n'))->groupBy('approval_status')->pluck('n', 'approval_status')->all();
            if ($this->status !== '') {
                $query->where('approval_status', $this->status);
            }
        }

        if (isset($def['group'])) {
            [$no, $parent] = $def['group'];
            $rows = $query->select($no, DB::raw("max({$parent}) as parent_part_number"), DB::raw('count(*) as items'), DB::raw('min(id) as id'))
                ->groupBy($no)->orderBy($no)->paginate(50);
            $columns = [$no => $def['singular'].' no', 'parent_part_number' => 'Part number', 'items' => 'Items'];
        } else {
            $columns = $def['list'];
            $select = array_merge(['id'], array_keys($columns), ($def['approval'] ?? false) ? ['approval_status'] : []);
            $rows = $query->select($select)->orderBy($def['key'][0])->paginate(50);
        }

        return view('bom::livewire.master-list', [
            'def' => $def, 'rows' => $rows, 'columns' => $columns, 'counts' => $counts,
            'total' => DB::table($def['table'])->where($def['filter'] ?? [])->count(),
        ]);
    }
}

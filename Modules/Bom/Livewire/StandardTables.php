<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Bom\Services\StandardTableService;

/** The BOM standard tables (old StandardTablesList and StandardTableCreation): pick a table, filter its rows, add or change one. */
class StandardTables extends Component
{
    use WithPagination;

    #[Url]
    public string $table = 'A001';

    /** @var array<string, string> */
    public array $filter = [];

    public string $status = '1';

    public string $category = '';

    public string $temp = '';

    public string $code = '';

    public bool $showForm = false;

    public ?int $editing = null;

    /** @var array<string, mixed> */
    public array $row = [];

    public string $notice = '';

    public function mount(StandardTableService $tables): void
    {
        Gate::authorize('bom.std.view');
        if (! isset($tables->definitions()[$this->table])) {
            $this->table = (string) array_key_first($tables->definitions());
        }
    }

    public function updated(string $property): void
    {
        if ($property === 'table') {
            $this->reset('filter', 'showForm', 'editing', 'row', 'notice');
        }
        if ($property === 'table' || str_starts_with($property, 'filter') || in_array($property, ['status', 'category', 'temp', 'code'], true)) {
            $this->resetPage();
        }
    }

    public function create(StandardTableService $tables): void
    {
        Gate::authorize('bom.std.edit');
        $this->resetErrorBag();
        $def = $tables->definition($this->table);
        $this->row = ['category' => '0', 'part_status' => '1', 'temp_flag' => false, 'remarks' => '',
            'params' => array_map(fn () => '', $def['params']) + array_intersect_key(array_filter($this->filter, fn ($v) => $v !== ''), $def['params']),
            'parts' => array_map(fn () => ['code' => '', 'qty' => ''], $def['parts'])];
        $this->editing = null;
        $this->showForm = true;
        $this->notice = '';
    }

    public function edit(int $id, StandardTableService $tables): void
    {
        Gate::authorize('bom.std.edit');
        $this->resetErrorBag();
        $r = DB::table('bom_std_rows')->where('table_code', $this->table)->find($id) ?? abort(404);
        $def = $tables->definition($this->table);
        $params = (array) json_decode((string) $r->params, true);
        $parts = (array) json_decode((string) $r->parts, true);
        $this->row = ['category' => (string) $r->category, 'part_status' => (string) $r->part_status, 'temp_flag' => (bool) $r->temp_flag, 'remarks' => (string) $r->remarks,
            'params' => array_map(fn ($k) => (string) ($params[$k] ?? ''), array_combine(array_keys($def['params']), array_keys($def['params']))),
            'parts' => array_map(fn ($f) => ['code' => (string) ($parts[$f]['code'] ?? ''), 'qty' => isset($parts[$f]['qty']) ? (string) (float) $parts[$f]['qty'] : ''], array_combine(array_keys($def['parts']), array_keys($def['parts'])))];
        $this->editing = $id;
        $this->showForm = true;
        $this->notice = '';
    }

    public function save(StandardTableService $tables): void
    {
        Gate::authorize('bom.std.edit');
        $this->resetErrorBag();
        $stdNo = $tables->save($this->table, $this->editing, $this->row, auth()->user());
        $this->notice = ($this->editing ? 'Saved' : 'Added')." Std no {$stdNo} in {$this->table}.";
        $this->reset('showForm', 'editing', 'row');
    }

    public function cancel(): void
    {
        $this->resetErrorBag();
        $this->reset('showForm', 'editing', 'row');
    }

    public function render(StandardTableService $tables): View
    {
        $defs = $tables->definitions();
        $def = $defs[$this->table];
        $rows = $tables->query($this->table, ['params' => $this->filter, 'status' => $this->status, 'category' => $this->category, 'temp' => $this->temp, 'code' => $this->code])->paginate(50);
        $rows->getCollection()->transform(function ($r) {
            $r->params = (array) json_decode((string) $r->params, true);
            $r->parts = (array) json_decode((string) $r->parts, true);

            return $r;
        });

        return view('bom::livewire.standard-tables', [
            'groups' => collect($defs)->map(fn ($d, $c) => ['code' => $c, 'name' => $d['name']])->groupBy(fn ($d) => $defs[$d['code']]['group']),
            'def' => $def,
            'rows' => $rows,
            'values' => $tables->values($this->table),
            'unknown' => $tables->unknownCodes($rows->getCollection()->flatMap(fn ($r) => array_column($r->parts, 'code'))),
            'statuses' => StandardTableService::STATUSES,
            'categories' => StandardTableService::CATEGORIES,
        ]);
    }
}

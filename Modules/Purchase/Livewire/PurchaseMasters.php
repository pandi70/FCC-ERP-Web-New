<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Purchase master tables (desktop "Masters Table" / PurchaseMaster), driven by config/masters.php. */
class PurchaseMasters extends Component
{
    use WithPagination;

    #[Url]
    public string $master = 'part-groups';

    #[Url(as: 'q')]
    public string $search = '';

    public ?int $editingId = null;

    public bool $editing = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize($this->viewPermission());
        if (! is_array(config($this->configKey().".{$this->master}.fields"))) {
            $this->master = $this->firstMaster();
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['master', 'search'], true)) {
            $this->resetPage();
            $this->editing = false;
        }
    }

    public function create(): void
    {
        Gate::authorize($this->managePermission());
        $this->editingId = null;
        $this->form = collect($this->def()['fields'])->map(fn ($f) => match ($f[1]) {
            'bool' => ($f[0] === 'Active'), 'kinds' => [], default => ''
        })->all();
        $this->editing = true;
        $this->resetErrorBag();
    }

    public function edit(int $id): void
    {
        Gate::authorize($this->managePermission());
        $row = (array) DB::table($this->def()['table'])->find($id);
        $this->editingId = $id;
        $this->form = collect($this->def()['fields'])->mapWithKeys(fn ($f, $k) => [$k => match ($f[1]) {
            'bool' => (bool) ($row[$k] ?? false), 'kinds' => json_decode((string) ($row[$k] ?? '[]'), true) ?: [], default => (string) ($row[$k] ?? ''),
        }])->all();
        $this->editing = true;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        Gate::authorize($this->managePermission());
        $def = $this->def();
        $rules = [];
        foreach ($def['fields'] as $k => $f) {
            $required = ($f[3] ?? false) ? 'required' : 'nullable';
            $rules["form.{$k}"] = match ($f[1]) {
                'text' => [$required, 'string', 'max:'.$f[2]],
                'int' => [$required, 'integer', 'min:0'],
                'num' => [$required, 'numeric', 'min:0'],
                'bool' => ['boolean'],
                'kinds' => ['array'],
                'select' => [$required, 'string'],
            };
        }
        $unique = $def['unique'] ?? [array_key_first($def['fields'])];
        $first = array_shift($unique);
        $rule = Rule::unique($def['table'], $first)->ignore($this->editingId);
        foreach ($unique as $col) {
            $rule->where($col, $this->form[$col] ?? null);
        }
        $rules["form.{$first}"][] = $rule;
        $this->validate($rules, [], collect($def['fields'])->mapWithKeys(fn ($f, $k) => ["form.{$k}" => strtolower($f[0])])->all());

        $values = collect($this->form)->map(fn ($v, $k) => match ($def['fields'][$k][1]) {
            'kinds' => json_encode(array_values($v)), 'bool' => (bool) $v, default => $v === '' ? null : $v,
        })->all() + ['updated_at' => now()];
        if ($this->editingId) {
            DB::table($def['table'])->where('id', $this->editingId)->update($values);
        } else {
            DB::table($def['table'])->insert($values + ['created_at' => now()]);
        }
        $this->editing = false;
        $this->notice = $def['label'].' saved.';
    }

    public function render(): View
    {
        $def = $this->def();
        $term = trim($this->search);
        $rows = DB::table($def['table'])
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => collect($def['search'] ?? ['description', 'code'])->each(fn ($c) => $w->orWhere($c, 'like', "%{$term}%"))))
            ->orderBy($def['order'])->when($def['order'] !== 'code' && isset($def['fields']['code']), fn ($q) => $q->orderBy('code'))->paginate(50);

        return view('purchase::livewire.purchase-masters', [
            'def' => $def, 'rows' => $rows,
            'manage' => $this->managePermission(),
            'masters' => collect(config($this->configKey()))->filter(fn ($m) => is_array($m) && isset($m['fields']))->map(fn ($m) => $m['label'])->all(),
            'sources' => $this->sources(),
            'kinds' => config($this->configKey().'.po_kinds') ?? [],
        ]);
    }

    /** @return array<string, mixed> */
    private function def(): array
    {
        return config($this->configKey().".{$this->master}");
    }

    protected function configKey(): string
    {
        return 'fcc_purchase_masters';
    }

    protected function firstMaster(): string
    {
        return 'part-groups';
    }

    protected function viewPermission(): string
    {
        return 'purchase.suppliers.view';
    }

    protected function managePermission(): string
    {
        return 'purchase.suppliers.manage';
    }

    /** @return array<string, array<string, string>> choices of the select fields */
    protected function sources(): array
    {
        return [
            'part_groups' => DB::table('pur_part_groups')->orderBy('code')->pluck('description', 'code')->all(),
            'natures' => DB::table('pur_natures')->orderBy('code')->pluck('description', 'code')->all(),
            'assessment_types' => config('fcc_purchase_masters.assessment_types'),
        ];
    }
}

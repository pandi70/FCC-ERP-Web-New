<?php

namespace Modules\Core\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Core\Models\LookupValue;
use Modules\Core\Services\LookupService;

class LookupManager extends Component
{
    #[Url]
    public string $list = '';

    /** Id of the value being edited, 0 for a new value, null when not editing. */
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $row = [];

    public function mount(LookupService $lookups): void
    {
        Gate::authorize('core.lookups.manage');

        if (! $lookups->exists($this->list)) {
            $this->list = array_key_first($lookups->definitions()) ?? '';
        }
    }

    public function updatedList(): void
    {
        abort_unless(app(LookupService::class)->exists($this->list), 404);
        $this->cancel();
    }

    public function create(LookupService $lookups): void
    {
        $this->editingId = 0;
        $this->row = [
            'legacy_id' => $lookups->nextId($this->list),
            'name' => '',
            'sort_order' => 0,
            'is_active' => true,
            'meta' => array_fill_keys(array_keys($lookups->definition($this->list)['fields'] ?? []), ''),
        ];
    }

    public function edit(int $id, LookupService $lookups): void
    {
        $value = LookupValue::query()->where('list', $this->list)->findOrFail($id);
        $fields = array_keys($lookups->definition($this->list)['fields'] ?? []);

        $this->editingId = $value->id;
        $this->row = [
            'legacy_id' => $value->legacy_id,
            'name' => $value->name,
            'sort_order' => $value->sort_order,
            'is_active' => $value->is_active,
            'meta' => array_merge(array_fill_keys($fields, ''), array_intersect_key($value->meta ?? [], array_flip($fields))),
        ];
    }

    public function cancel(): void
    {
        $this->editingId = null;
        $this->row = [];
        $this->resetValidation();
    }

    public function save(LookupService $lookups): void
    {
        Gate::authorize('core.lookups.manage');
        abort_unless($lookups->exists($this->list), 404);

        $fields = array_keys($lookups->definition($this->list)['fields'] ?? []);
        $rules = [
            'row.name' => ['required', 'string', 'max:255'],
            'row.sort_order' => ['required', 'integer', 'min:0'],
            'row.is_active' => ['boolean'],
            'row.legacy_id' => [
                'required', 'integer', 'min:1',
                Rule::unique('lookup_values', 'legacy_id')->where('list', $this->list)->ignore($this->editingId ?: null),
            ],
        ];
        foreach ($fields as $field) {
            $rules["row.meta.{$field}"] = ['nullable', 'string', 'max:100'];
        }

        $data = $this->validate($rules, [], ['row.legacy_id' => 'id', 'row.name' => 'name'])['row'];

        $attributes = [
            'name' => $data['name'],
            'sort_order' => (int) $data['sort_order'],
            'is_active' => (bool) ($data['is_active'] ?? false),
            'meta' => $fields === [] ? null : array_intersect_key($data['meta'] ?? [], array_flip($fields)),
        ];

        if ($this->editingId) {
            // The id is never changed after creation: saved documents refer to it.
            LookupValue::query()->where('list', $this->list)->findOrFail($this->editingId)->update($attributes);
        } else {
            LookupValue::create($attributes + ['list' => $this->list, 'legacy_id' => (int) $data['legacy_id']]);
        }

        $this->cancel();
        session()->flash('status', 'Saved.');
    }

    public function render(LookupService $lookups): View
    {
        $definitions = $lookups->definitions();
        $groups = collect($definitions)->groupBy('group', true)->map(fn ($items) => $items->map(fn ($d) => $d['label']));

        return view('core::livewire.lookup-manager', [
            'groups' => $groups,
            'definition' => $definitions[$this->list] ?? null,
            'values' => LookupValue::query()->where('list', $this->list)->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }
}

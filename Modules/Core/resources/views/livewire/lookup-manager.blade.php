<div>
    @if (session('status'))
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-list-ul"></i>Lookup list</h2>
            <div class="toolbar">
                <select class="form-control" wire:model.live="list" style="min-width:320px">
                    @foreach ($groups as $group => $lists)
                        <optgroup label="{{ $group }}">
                            @foreach ($lists as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                @if ($definition)
                    <span class="badge badge-blue" title="Table in the old SQL Server ERP">{{ $definition['legacy_table'] ?? '-' }}</span>
                @endif
            </div>
        </div>
    </div>

    @if ($definition)
        @php($fields = $definition['fields'] ?? [])
        <div class="card">
            <div class="card-header">
                <h2>{{ $definition['label'] }} ({{ $values->count() }})</h2>
                @if ($editingId === null)
                    <button type="button" class="btn btn-primary btn-sm" wire:click="create"><i class="fa-solid fa-plus"></i> Add value</button>
                @endif
            </div>

            <div class="table-wrap">
                <table class="list">
                    <thead>
                    <tr>
                        <th class="num">Id</th>
                        <th>Name</th>
                        @foreach ($fields as $label)
                            <th>{{ $label }}</th>
                        @endforeach
                        <th class="num">Sort</th>
                        <th>Status</th>
                        <th class="num">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @if ($editingId === 0)
                        @include('core::livewire.partials.lookup-edit-row', ['fields' => $fields, 'isNew' => true])
                    @endif
                    @forelse ($values as $value)
                        @if ($editingId === $value->id)
                            @include('core::livewire.partials.lookup-edit-row', ['fields' => $fields, 'isNew' => false])
                        @else
                            <tr wire:key="value-{{ $value->id }}">
                                <td class="num">{{ $value->legacy_id }}</td>
                                <td class="strong">{{ $value->name }}</td>
                                @foreach ($fields as $field => $label)
                                    <td>{{ $value->meta[$field] ?? '' }}</td>
                                @endforeach
                                <td class="num">{{ $value->sort_order }}</td>
                                <td>
                                    @if ($value->is_active)
                                        <span class="badge badge-green">Active</span>
                                    @else
                                        <span class="badge badge-gray">Inactive</span>
                                    @endif
                                </td>
                                <td class="num">
                                    @if ($editingId === null)
                                        <button type="button" class="btn btn-sm btn-edit" wire:click="edit({{ $value->id }})" title="Edit"><i class="fa-solid fa-pen-to-square"></i></button>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @empty
                        @if ($editingId !== 0)
                            <tr><td colspan="{{ 5 + count($fields) }}"><div class="empty-state"><i class="fa-solid fa-inbox"></i>No values yet. Import them from the old ERP or add them here.</div></td></tr>
                        @endif
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer muted"><i class="fa-solid fa-circle-info"></i> Values cannot be deleted because old documents may still use them. Set them to inactive instead.</div>
        </div>
    @endif
</div>

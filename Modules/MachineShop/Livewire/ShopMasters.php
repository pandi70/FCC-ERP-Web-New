<?php

namespace Modules\MachineShop\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/** Machines and operations, one section below the other. */
class ShopMasters extends Component
{
    /** @var array<string, mixed> */
    public array $machine = ['code' => '', 'name' => '', 'machine_type' => '', 'make' => '', 'hourly_cost' => '', 'inactive' => false];

    /** @var array<string, mixed> */
    public array $operation = ['code' => '', 'name' => '', 'stellite' => false];

    public ?int $machineId = null;

    public ?int $operationId = null;

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('machineshop.view');
    }

    public function editMachine(int $id): void
    {
        $m = DB::table('ms_machines')->find($id) ?? abort(404);
        $this->machineId = $m->id;
        $this->machine = ['code' => $m->code, 'name' => $m->name, 'machine_type' => (string) $m->machine_type, 'make' => (string) $m->make, 'hourly_cost' => (float) $m->hourly_cost, 'inactive' => (bool) $m->inactive];
    }

    public function saveMachine(): void
    {
        Gate::authorize('machineshop.masters');
        $this->validate(['machine.code' => ['required', 'string', 'max:20', Rule::unique('ms_machines', 'code')->ignore($this->machineId)], 'machine.name' => ['required', 'string', 'max:120'], 'machine.hourly_cost' => ['required', 'numeric', 'min:0'], 'machine.machine_type' => ['nullable', 'string', 'max:60'], 'machine.make' => ['nullable', 'string', 'max:80']],
            [], ['machine.code' => 'code', 'machine.name' => 'name', 'machine.hourly_cost' => 'hourly cost']);
        DB::table('ms_machines')->updateOrInsert(['id' => $this->machineId], $this->machine + ['updated_at' => now()]);
        $this->machineId = null;
        $this->machine = ['code' => '', 'name' => '', 'machine_type' => '', 'make' => '', 'hourly_cost' => '', 'inactive' => false];
        $this->notice = 'Machine saved.';
    }

    public function editOperation(int $id): void
    {
        $o = DB::table('ms_operations')->find($id) ?? abort(404);
        $this->operationId = $o->id;
        $this->operation = ['code' => $o->code, 'name' => $o->name, 'stellite' => (bool) $o->stellite];
    }

    public function saveOperation(): void
    {
        Gate::authorize('machineshop.masters');
        $this->validate(['operation.code' => ['required', 'string', 'max:20', Rule::unique('ms_operations', 'code')->ignore($this->operationId)], 'operation.name' => ['required', 'string', 'max:120']], [], ['operation.code' => 'code', 'operation.name' => 'name']);
        DB::table('ms_operations')->updateOrInsert(['id' => $this->operationId], $this->operation + ['updated_at' => now()]);
        $this->operationId = null;
        $this->operation = ['code' => '', 'name' => '', 'stellite' => false];
        $this->notice = 'Operation saved.';
    }

    public function render(): View
    {
        return view('machineshop::livewire.shop-masters', ['machines' => DB::table('ms_machines')->orderBy('code')->get(), 'operations' => DB::table('ms_operations')->orderBy('code')->get()]);
    }
}

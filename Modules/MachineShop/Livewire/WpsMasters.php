<?php

namespace Modules\MachineShop\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/** WPS Base, Doc, Master and Material Code Mapping (desktop 11.MachineShop), one section below the other. */
class WpsMasters extends Component
{
    public const KINDS = ['weld_type' => 'Weld type', 'process' => 'Welding process', 'base_material' => 'Base material', 'filler_metal' => 'Filler metal', 'thickness' => 'Qualified thickness'];

    /** @var array<string, string> */
    public array $base = ['kind' => 'weld_type', 'description' => ''];

    /** @var array<string, mixed> */
    public array $doc = ['wps_number' => '', 'issue_number' => '', 'description' => ''];

    /** @var array<string, string> */
    public array $wps = ['weld_type_id' => '', 'process_id' => '', 'base_material_id' => '', 'filler_metal_id' => '', 'thickness_id' => '', 'wps_doc_id' => '', 'qualified_on' => ''];

    /** @var array<string, string> */
    public array $map = ['material_code' => '', 'operation_code' => '', 'wps_doc_id' => ''];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('machineshop.view');
    }

    private function code(): string
    {
        return auth()->user()->empcode ?: auth()->user()->username;
    }

    public function saveBase(): void
    {
        Gate::authorize('machineshop.masters');
        $this->validate(['base.kind' => ['required', 'in:'.implode(',', array_keys(self::KINDS))], 'base.description' => ['required', 'string', 'max:120']], [], ['base.description' => 'description']);
        DB::table('ms_wps_base')->insert($this->base + ['updated_by_code' => $this->code(), 'created_at' => now(), 'updated_at' => now()]);
        $this->base['description'] = '';
        $this->notice = 'WPS base value saved.';
    }

    /** A new issue replaces the old one: earlier issues of the number go inactive (desktop WPS Doc Master). */
    public function saveDoc(): void
    {
        Gate::authorize('machineshop.masters');
        $this->validate(['doc.wps_number' => ['required', 'string', 'max:40'], 'doc.issue_number' => ['required', 'integer', 'min:0'], 'doc.description' => ['nullable', 'string', 'max:255']], ['doc.issue_number.required' => 'Kindly select the issue number.'], ['doc.wps_number' => 'WPS number', 'doc.issue_number' => 'issue number']);
        $number = trim($this->doc['wps_number']);
        if (DB::table('ms_wps_docs')->where('wps_number', $number)->where('issue_number', (int) $this->doc['issue_number'])->exists()) {
            $this->addError('doc.issue_number', 'This issue already exists.');

            return;
        }
        DB::transaction(function () use ($number) {
            DB::table('ms_wps_docs')->where('wps_number', $number)->update(['active' => false, 'updated_at' => now()]);
            DB::table('ms_wps_docs')->insert(['wps_number' => $number, 'issue_number' => (int) $this->doc['issue_number'], 'description' => trim((string) $this->doc['description']) ?: null, 'active' => true, 'updated_by_code' => $this->code(), 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->doc = ['wps_number' => '', 'issue_number' => '', 'description' => ''];
        $this->notice = 'WPS document saved.';
    }

    public function saveWps(): void
    {
        Gate::authorize('machineshop.masters');
        $messages = ['wps.weld_type_id.required' => 'Kindly select the weld type.', 'wps.process_id.required' => 'Kindly select the weld process.', 'wps.base_material_id.required' => 'Kindly select the base material.', 'wps.filler_metal_id.required' => 'Kindly select the filler metal.', 'wps.thickness_id.required' => 'Kindly select the qualified thickness.', 'wps.wps_doc_id.required' => 'Kindly select the WPS document.'];
        $this->validate(['wps.weld_type_id' => ['required', 'integer'], 'wps.process_id' => ['required', 'integer'], 'wps.base_material_id' => ['required', 'integer'], 'wps.filler_metal_id' => ['required', 'integer'], 'wps.thickness_id' => ['required', 'integer'], 'wps.wps_doc_id' => ['required', 'integer'], 'wps.qualified_on' => ['nullable', 'date']], $messages);
        DB::table('ms_wps')->insert(array_merge($this->wps, ['qualified_on' => $this->wps['qualified_on'] ?: null, 'updated_by_code' => $this->code(), 'created_at' => now(), 'updated_at' => now()]));
        $this->wps = array_map(fn () => '', $this->wps);
        $this->notice = 'WPS saved.';
    }

    public function saveMap(): void
    {
        Gate::authorize('machineshop.masters');
        $this->validate(['map.material_code' => ['required', 'string', 'max:40'], 'map.operation_code' => ['required', 'string'], 'map.wps_doc_id' => ['required', 'integer']], ['map.wps_doc_id.required' => 'Kindly select the WPS document.', 'map.operation_code.required' => 'Kindly select the operation.'], ['map.material_code' => 'material code']);
        DB::table('ms_wps_materials')->updateOrInsert(['material_code' => trim($this->map['material_code']), 'operation_code' => $this->map['operation_code'], 'wps_doc_id' => (int) $this->map['wps_doc_id']], ['active' => true, 'updated_by_code' => $this->code(), 'updated_at' => now()]);
        $this->map = ['material_code' => '', 'operation_code' => '', 'wps_doc_id' => ''];
        $this->notice = 'Material mapping saved.';
    }

    public function render(): View
    {
        $base = DB::table('ms_wps_base')->orderBy('kind')->orderBy('description')->get();

        return view('machineshop::livewire.wps-masters', ['kinds' => self::KINDS, 'baseRows' => $base, 'byKind' => $base->groupBy('kind')->map(fn ($g) => $g->pluck('description', 'id')->all())->all(),
            'docs' => DB::table('ms_wps_docs')->orderBy('wps_number')->orderByDesc('issue_number')->get(), 'activeDocs' => DB::table('ms_wps_docs')->where('active', true)->orderBy('wps_number')->pluck('wps_number', 'id')->all(),
            'operations' => DB::table('ms_operations')->orderBy('name')->pluck('name', 'code')->all(),
            'wpsRows' => DB::table('ms_wps as w')->join('ms_wps_docs as d', 'd.id', '=', 'w.wps_doc_id')->orderBy('d.wps_number')->get(['w.*', 'd.wps_number']), 'maps' => DB::table('ms_wps_materials as m')->join('ms_wps_docs as d', 'd.id', '=', 'm.wps_doc_id')->orderBy('m.material_code')->get(['m.material_code', 'm.operation_code', 'd.wps_number'])]);
    }
}

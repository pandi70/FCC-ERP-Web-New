<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Bom\Services\MasterApprovalService;
use Modules\Bom\Support\BomMasters;

/**
 * One BOM master record with everything kept from the old table, how it is linked
 * (part number <-> part code / material code, tree and cluster structure) and approval.
 */
class MasterView extends Component
{
    #[Locked]
    public string $master;

    #[Locked]
    public int $recordId;

    public string $reason = '';

    public string $notice = '';

    public function mount(string $master, int $recordId): void
    {
        Gate::authorize('bom.masters.view');
        abort_unless(BomMasters::exists($master) && $master !== 'reference', 404);
        $this->master = $master;
        $this->recordId = $recordId;
        $this->record();
    }

    public function approve(MasterApprovalService $approvals): void
    {
        Gate::authorize('bom.masters.approve');
        $approvals->approve($this->master, $this->recordId, auth()->user());
        $this->notice = 'Approved.';
    }

    public function returnForCorrection(MasterApprovalService $approvals): void
    {
        Gate::authorize('bom.masters.approve');
        $approvals->returnForCorrection($this->master, $this->recordId, $this->reason, auth()->user());
        $this->reason = '';
        $this->notice = 'Returned for correction.';
    }

    public function render(): View
    {
        $def = BomMasters::definition($this->master);
        $record = $this->record();
        $data = ['def' => $def, 'record' => $record, 'fields' => BomMasters::fields($this->master),
            'extra' => json_decode((string) ($record->extra ?? ''), true) ?: [], 'names' => BomMasters::referenceNames($this->master, $record)];

        $pn = fn ($numbers) => DB::table('bom_part_numbers')->whereIn('part_number', $numbers)->pluck('description', 'part_number')->all();
        $showLink = fn (string $master, string $column, ?string $value) => $value === null ? null
            : DB::table(BomMasters::definition($master)['table'])->where($column, $value)->value('id');

        switch ($def['variant_of'] ?? $this->master) {
            case 'part-numbers':
                $data['links'] = [
                    'Part code' => [$record->part_code, $showLink('part-codes', 'part_code', $record->part_code), 'part-codes',
                        DB::table('bom_part_codes')->where('part_code', $record->part_code)->value('description')],
                    'Material code' => [$record->mat_code, $showLink('material-codes', 'mat_code', $record->mat_code), 'material-codes',
                        DB::table('bom_material_codes')->where('mat_code', $record->mat_code)->value('description')],
                ];
                foreach (['trees' => 'bom_tree_items', 'clusters' => 'bom_cluster_items'] as $key => $table) {
                    $no = BomMasters::definition($key)['group'][0];
                    $data['structure'][$key] = [
                        'children' => DB::table($table)->where('parent_part_number', $record->part_number)->orderBy($no)->orderBy('order_by')->get(),
                        'usedIn' => DB::table($table)->where('child_part_number', $record->part_number)->orderBy($no)->limit(100)->get(),
                    ];
                }
                $children = collect($data['structure'])->flatMap(fn ($s) => $s['children']->pluck('child_part_number')->merge($s['usedIn']->pluck('parent_part_number')));
                $data['pnNames'] = $pn($children->filter()->unique()->all());
                break;
            case 'part-codes':
            case 'material-codes':
                $column = ($def['variant_of'] ?? $this->master) === 'part-codes' ? 'part_code' : 'mat_code';
                $query = DB::table('bom_part_numbers')->where($column, $record->{$column});
                $data['partNumbers'] = ['count' => (clone $query)->count(), 'rows' => $query->orderBy('part_number')->limit(50)->get(['id', 'part_number', 'description', 'approval_status'])];
                break;
            case 'trees':
            case 'clusters':
                $no = $def['group'][0];
                $data['items'] = DB::table($def['table'])->where($no, $record->{$no})->orderBy('order_by')->get();
                $data['pnNames'] = $pn($data['items']->pluck('child_part_number')->push($record->parent_part_number)->filter()->unique()->all());
                $data['pnIds'] = DB::table('bom_part_numbers')->whereIn('part_number', array_keys($data['pnNames']))->pluck('id', 'part_number')->all();
                break;
        }

        return view('bom::livewire.master-view', $data);
    }

    private function record(): object
    {
        return DB::table(BomMasters::definition($this->master)['table'])->find($this->recordId) ?? abort(404);
    }
}

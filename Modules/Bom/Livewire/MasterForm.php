<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Bom\Services\BomNumbering;
use Modules\Bom\Services\MasterWriter;
use Modules\Bom\Support\BomMasters;

/**
 * New / modify for the BOM masters (desktop Masters menu: Part Code with product, resource
 * and customer part codes, Material Code by category, Part Number, Batch Code, Tree, Cluster).
 */
class MasterForm extends Component
{
    public const EDITABLE = ['part-codes', 'resource-codes', 'customer-codes', 'material-codes', 'part-numbers', 'batch-codes', 'trees', 'clusters'];

    /** Part code pages and the kind of part code each creates. */
    public const KINDS = ['part-codes' => 'product', 'resource-codes' => 'resource', 'customer-codes' => 'customer'];

    #[Locked]
    public string $master;

    /** Master the form works as: a resource / customer part number page is a part code form. */
    #[Locked]
    public string $type;

    #[Locked]
    public ?int $recordId = null;

    /** Tree / cluster number or batch code being modified. */
    #[Locked]
    public ?string $code = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** Batch code lines, or tree / cluster children. @var list<array<string, mixed>> */
    public array $items = [];

    public string $parent = '';

    public function mount(string $master, ?int $recordId = null): void
    {
        abort_unless(in_array($master, self::EDITABLE, true), 404);
        Gate::authorize($recordId === null ? 'bom.masters.create' : 'bom.masters.update');
        $this->master = $master;
        $this->type = BomMasters::definition($master)['variant_of'] ?? $master;
        $this->recordId = $recordId;
        $master = $this->type;

        $row = $recordId === null ? null : (DB::table(BomMasters::definition($master)['table'])->find($recordId) ?? abort(404));
        match ($master) {
            'part-codes' => $this->form = $row ? array_replace($this->fromRow($row, 'PartCodeMaster', MasterWriter::PART_CODE_EXTRA), ['kind' => match ($row->kind) {
                'R' => 'resource', 'C' => 'customer', default => 'product'
            }])
                : ['kind' => 'product', 'part_status' => '1', 'part_category' => '0', 'uom' => 'Each', 'rspare' => false, 'tooling_pattern_required' => false, 'part_designed' => false],
            'material-codes' => $this->form = $row ? $this->fromRow($row, 'MaterialCodeMaster', array_combine(MasterWriter::MATERIAL_EXTRA, MasterWriter::MATERIAL_EXTRA))
                + ['category' => $row->material_flag]
                : ['category' => 'M01', 'std_spl' => '0', 'material_status' => '1'],
            'part-numbers' => $this->form = $row ? $this->fromRow($row, 'PartNumberMaster', ['special_remarks' => 'splpartremarks'])
                : ['part_status' => 'A', 'part_category' => '0', 'mat_code' => '', 'batch_code' => '', 'rec_spare' => false],
            'batch-codes' => $this->loadBatch($row),
            'trees', 'clusters' => $this->loadStructure($row),
        };
        // Some old records have no status or category: offer the usual defaults instead of blocking the change
        if ($row && in_array($master, ['part-codes', 'part-numbers'], true)) {
            $this->form['part_status'] = ($this->form['part_status'] ?? '') !== '' ? $this->form['part_status'] : ($master === 'part-codes' ? '1' : 'A');
            $this->form['part_category'] = ($this->form['part_category'] ?? '') !== '' ? $this->form['part_category'] : '0';
        }
        if ($this->master !== $this->type) { // resource / customer part number page: that kind only
            $this->form['kind'] = self::KINDS[$this->master];
        }
        if ($master === 'part-codes' && $row && ($this->form['customer_part_no'] ?? '') === '' && $this->form['kind'] === 'customer') {
            $this->form['customer_part_no'] = (string) $row->suggested_part_code; // the desktop kept it there
        }
    }

    public function addItem(): void
    {
        $this->items[] = $this->type === 'batch-codes' ? ['description' => '', 'ref_docs' => '', 'issue_no' => ''] : ['child_part_number' => '', 'qty' => 1, 'lead_days' => ''];
    }

    public function removeItem(int $i): void
    {
        unset($this->items[$i]);
        $this->items = array_values($this->items);
    }

    /** Selecting a part code fills the part number's type, unit and description (desktop PartNumberCreation). */
    public function updatedFormPartCode(): void
    {
        if ($this->type !== 'part-numbers' || $this->recordId !== null) {
            return;
        }
        $code = DB::table('bom_part_codes')->where('part_code', trim((string) $this->form['part_code']))->first();
        if ($code) {
            $this->form['part_type'] = $code->part_type;
            $this->form['uom'] = $code->uom;
            $this->form['description'] = $this->suggestedPartNumberDescription();
        }
    }

    public function updatedFormMatCode(): void
    {
        if ($this->type === 'part-numbers' && $this->recordId === null) {
            $this->form['description'] = $this->suggestedPartNumberDescription();
        }
    }

    /** The component table gives the part type (desktop FilltablenoPMAX "parttype"). */
    public function updatedFormComponentTable(): void
    {
        $extra = json_decode((string) DB::table('bom_reference_values')->where(['list' => 'component_table', 'code' => $this->form['component_table'] ?? ''])->value('extra'), true);
        $type = $extra['MasterTableComponent']['parttype'] ?? null;
        if ($type) {
            $this->form['part_type'] = $type;
        }
    }

    public function save(MasterWriter $writer)
    {
        Gate::authorize($this->recordId === null && $this->code === null ? 'bom.masters.create' : 'bom.masters.update');
        $this->validate($this->rules(), [], $this->attributes());
        $user = auth()->user();

        $id = match ($this->type) {
            'part-codes' => $writer->savePartCode($this->form, $this->recordId, $user),
            'material-codes' => $writer->saveMaterialCode($this->form, $this->recordId, $user),
            'part-numbers' => $writer->savePartNumber($this->form, $this->recordId, $user),
            'batch-codes' => DB::table('bom_batch_codes')->where('batch_code', $writer->saveBatchCode($this->code, $this->items, $user))->orderByDesc('id')->value('id'),
            'trees', 'clusters' => DB::table(BomMasters::definition($this->type)['table'])
                ->where($this->type === 'trees' ? 'tree_no' : 'cluster_no', $writer->saveStructure($this->type, $this->code, trim($this->parent), $this->cleanItems(), $user))->value('id'),
        };
        $def = BomMasters::definition($this->master);
        session()->flash('status', $def['singular'].($this->recordId || $this->code ? ' changed' : ' created').(($def['approval'] ?? false) ? ' and issued for approval.' : '.'));

        return $this->redirectRoute('bom.show', ['master' => $this->master, 'id' => $id]);
    }

    public function render(): View
    {
        $def = BomMasters::definition($this->master);

        return view('bom::livewire.master-form', ['def' => $def, 'type' => $this->type, 'editing' => $this->recordId !== null || $this->code !== null] + $this->options() + ['preview' => $this->preview()]);
    }

    /** The code the record will get, shown before saving. */
    private function preview(): ?string
    {
        if ($this->recordId !== null || $this->code !== null) {
            return null;
        }
        $numbers = app(BomNumbering::class);
        $f = $this->form;

        return match ($this->type) {
            'part-codes' => match ($f['kind']) {
                'product' => ($f['part_group'] ?? '') !== '' && ($f['component_table'] ?? '') !== ''
                    ? BomNumbering::productCode($f['component_table'], $numbers->productRunning($f['part_group'], $f['component_table']), $f['ext1'] ?? null, $f['ext2'] ?? null) : null,
                'resource' => $numbers->resourceCode(),
                'customer' => ($f['customer'] ?? '') !== '' ? $numbers->customerCode($f['customer']) : null,
                default => null,
            },
            'material-codes' => isset(BomNumbering::MATERIAL_PREFIX[$f['category'] ?? '']) ? $numbers->materialCode($f['category']) : null,
            'part-numbers' => ($f['part_code'] ?? '') !== '' && ($f['mat_code'] ?? '') !== '' ? BomNumbering::partNumber(trim($f['part_code']), trim($f['mat_code']), $f['batch_code'] ?? null) : null,
            'batch-codes' => $numbers->batchCode(),
            'trees' => $numbers->treeNo(),
            'clusters' => $numbers->clusterNo(),
        };
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        $list = fn (string $name) => DB::table('bom_reference_values')->where('list', $name)->orderByRaw('LENGTH(code), code')->pluck('name', 'code')->all();
        $o = ['partTypes' => $list('part_type'), 'statuses' => $list('part_status'), 'categories' => $list('part_category')];

        switch ($this->type) {
            case 'part-codes':
                $groups = $list('part_group');
                $tables = [];
                $group = $groups[$this->form['part_group'] ?? ''] ?? null;
                if ($group !== null) {
                    foreach (DB::table('bom_reference_values')->where('list', 'component_table')->orderBy('name')->get(['code', 'name', 'extra']) as $t) {
                        $g = json_decode((string) $t->extra, true)['MasterTableComponent']['componentgroup'] ?? '';
                        if (strcasecmp(trim($g), 'P/C '.$group) === 0) {
                            $tables[$t->code] = $t->code.' - '.$t->name;
                        }
                    }
                }
                $resources = [];
                foreach (DB::table('bom_reference_values')->where('list', 'resource_table')->orderBy('code')->get(['code', 'name', 'extra']) as $r) {
                    $resources[$r->code] = (json_decode((string) $r->extra, true)['Resourcecategorymaster']['resource_category'] ?? '').' / '.$r->name;
                }
                $o += ['partGroups' => $groups, 'componentTables' => $tables, 'resourceTables' => $resources, 'customers' => $list('customer'),
                    'units' => DB::table('bom_part_codes')->whereNotNull('uom')->distinct()->orderBy('uom')->pluck('uom')->all()];
                break;
            case 'material-codes':
                $flag = $this->form['category'] ?? 'M01';
                $grades = [];
                foreach (DB::table('bom_reference_values')->where('list', 'material_grade')->where('code', 'like', $flag.'-%')->orderBy('name')->get(['code', 'name']) as $g) {
                    $grades[Str::after($g->code, '-')] = $g->name;
                }
                $source = ['MR09' => 'M01', 'MR10' => 'M03', 'MR11' => 'M04'][$flag] ?? null; // M/C parts from RM, assemblies from M/C trims
                $o += ['flags' => $list('material_flag'), 'groups' => $list('material_group'), 'forms' => $list('material_form'), 'grades' => $grades,
                    'baseSpecs' => $list('base_spec'), 'chemistry' => $list('chemistry'), 'mechanical' => $list('mechanical'),
                    'componentGroups' => $list('component_group'), 'componentCategories' => $list('component_category'),
                    'subCodes' => $source === null ? [] : DB::table('bom_material_codes')->where('mat_code', 'like', $source.'%')->where('approval_status', 'approved')
                        ->orderBy('mat_code')->get(['mat_code', 'description'])->mapWithKeys(fn ($m) => [$m->mat_code => $m->mat_code.' - '.Str::limit((string) $m->description, 70)])->all(),
                    'panel' => match ($flag) {
                        'M01' => 'raw', 'MR09', 'MR10' => 'machined', 'MR11' => 'assembly', default => 'purchased'
                    }];
                break;
            case 'part-numbers':
                $f = $this->form;
                $o += ['batchCodes' => DB::table('bom_batch_codes')->select('batch_code', DB::raw('max(description) as description'))->groupBy('batch_code')->orderBy('batch_code')->pluck('description', 'batch_code')->all(),
                    'certifications' => $list('certification'), 'tpis' => $list('tpi'),
                    'units' => DB::table('bom_part_codes')->whereNotNull('uom')->distinct()->orderBy('uom')->pluck('uom')->all(),
                    'pnStatuses' => ['A' => 'Active'] + $list('part_status'),
                    'partCodeRow' => ($f['part_code'] ?? '') !== '' ? DB::table('bom_part_codes')->where('part_code', trim($f['part_code']))->first(['part_code', 'description', 'part_type', 'approval_status']) : null,
                    'matCodeRow' => ($f['mat_code'] ?? '') !== '' ? DB::table('bom_material_codes')->where('mat_code', trim($f['mat_code']))->first(['mat_code', 'description', 'approval_status']) : null];
                break;
            case 'trees':
            case 'clusters':
                $numbers = array_filter(array_merge([trim($this->parent)], array_map(fn ($i) => trim((string) $i['child_part_number']), $this->items)));
                $o += ['pn' => DB::table('bom_part_numbers')->whereIn('part_number', $numbers)->get(['part_number', 'description', 'part_type'])->keyBy('part_number')->all()];
                break;
        }

        return $o;
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        $text = fn (int $max, bool $required = false) => [$required ? 'required' : 'nullable', 'string', "max:{$max}"];
        $new = $this->recordId === null;

        return match ($this->type) {
            'part-codes' => [
                'form.kind' => ['required', 'in:product,resource,customer'],
                'form.part_group' => [$new && $this->form['kind'] === 'product' ? 'required' : 'nullable', 'string'],
                'form.component_table' => [$new && $this->form['kind'] === 'product' ? 'required' : 'nullable', 'string'],
                'form.ext1' => $text(5), 'form.ext2' => $text(5), 'form.part_code' => $text(18),
                'form.resource_table' => [$new && $this->form['kind'] === 'resource' ? 'required' : 'nullable', 'string'],
                'form.customer' => [$new && $this->form['kind'] === 'customer' ? 'required' : 'nullable', 'string'],
                'form.customer_part_no' => [$this->form['kind'] === 'customer' ? 'required' : 'nullable', 'string', 'max:28'],
                'form.mrp_code' => $text(20), 'form.supplied_by' => $text(40),
                'form.description' => $text(100, true), 'form.part_type' => ['required', 'string'], 'form.part_status' => ['required', 'string'],
                'form.part_category' => ['required', 'string'], 'form.uom' => $text(20, true), 'form.ref_document' => $text(50), 'form.issue_no' => $text(20),
                'form.weight' => ['nullable', 'numeric', 'min:0'], 'form.special_remarks' => $text(50), 'form.design_input' => $text(200),
                'form.schedule_drawing' => ['nullable', 'in:Yes,No'], 'form.rspare' => ['boolean'], 'form.tooling_pattern_required' => ['boolean'], 'form.part_designed' => ['boolean'],
            ],
            'material-codes' => [
                'form.category' => ['required', 'in:'.implode(',', array_keys(BomNumbering::MATERIAL_PREFIX))],
                'form.description' => $text(150, true), 'form.add_description' => $text(150),
                'form.material_group' => $text(20), 'form.material_form' => $text(20), 'form.material_grade' => $text(40), 'form.base_spec' => $text(150),
                'form.nace' => ['nullable', 'in:0,1'], 'form.ped' => ['nullable', 'in:0,1'], 'form.api' => ['nullable', 'in:0,1'], 'form.impact_test' => ['nullable', 'in:0,1'],
                'form.std_spl' => ['required', 'in:0,1'], 'form.material_status' => ['required', 'in:1,2'], 'form.ref_docs' => $text(50), 'form.issue_no' => $text(20),
                'form.special_remarks' => $text(255), 'form.sub_material_code1' => [in_array($this->form['category'] ?? '', ['MR09', 'MR10', 'MR11'], true) && $new ? 'required' : 'nullable', 'string'],
                'form.sub_material_code2' => $text(30), 'form.sub_material_code3' => $text(30), 'form.sub_material_code4' => $text(30),
                'form.chemistry' => $text(10), 'form.mechanical' => $text(10), 'form.heattreatmentno' => $text(10), 'form.testcoupon' => $text(10),
                'form.mtpt' => $text(10), 'form.rtut' => $text(10), 'form.rtreqd' => ['nullable', 'in:0,1'], 'form.componentgrp' => $text(10),
                'form.componentcategory' => $text(10), 'form.productseries1' => $text(40), 'form.coating' => $text(40), 'form.gaskettype' => $text(40),
                'form.assemblycode' => $text(20), 'form.splrequirement' => $text(100),
            ],
            'part-numbers' => [
                'form.part_code' => [$new ? 'required' : 'nullable', 'string', 'max:30'], 'form.mat_code' => [$new ? 'required' : 'nullable', 'string', 'max:30'],
                'form.batch_code' => $text(40), 'form.description' => $text(100, true), 'form.part_type' => ['required', 'string'],
                'form.part_category' => ['required', 'string'], 'form.part_status' => ['required', 'string'], 'form.uom' => $text(20, true),
                'form.estimated_cost' => ['required', 'numeric', 'min:0'], 'form.batch_size' => ['required', 'numeric', 'min:0'], 'form.recommended_stock' => ['required', 'numeric', 'min:0'],
                'form.estimated_weight' => ['nullable', 'numeric', 'min:0'], 'form.rec_spare' => ['boolean'], 'form.cert_code' => $text(20), 'form.tpi_code' => $text(20),
                'form.special_remarks' => $text(255), 'form.inactive_reason' => $text(255),
            ],
            'batch-codes' => ['items' => ['required', 'array', 'min:1'], 'items.*.description' => $text(1000, true), 'items.*.ref_docs' => $text(150), 'items.*.issue_no' => $text(20)],
            'trees', 'clusters' => ['parent' => ['required', 'string', 'max:60'], 'items' => ['required', 'array', 'min:1'],
                'items.*.child_part_number' => ['required', 'string', 'max:60'], 'items.*.qty' => ['required', 'numeric', 'gt:0'], 'items.*.lead_days' => ['nullable', 'integer', 'min:0']],
        };
    }

    /** @return array<string, string> */
    private function attributes(): array
    {
        return ['form.part_code' => 'part code', 'form.mat_code' => 'material code', 'form.component_table' => 'component table', 'form.part_group' => 'part group',
            'form.resource_table' => 'resource sub category', 'form.customer_part_no' => 'customer part number', 'form.part_type' => 'part type',
            'form.sub_material_code1' => 'first material', 'items.*.child_part_number' => 'child part number', 'items.*.qty' => 'qty',
            'items.*.description' => 'description', 'parent' => 'top part number'];
    }

    /** @return list<array<string, mixed>> */
    private function cleanItems(): array
    {
        return array_values(array_map(fn ($i) => ['child_part_number' => trim((string) $i['child_part_number']), 'qty' => $i['qty'], 'lead_days' => $i['lead_days'] ?? null], $this->items));
    }

    private function suggestedPartNumberDescription(): string
    {
        $pc = DB::table('bom_part_codes')->where('part_code', trim((string) ($this->form['part_code'] ?? '')))->value('description');
        $mc = DB::table('bom_material_codes')->where('mat_code', trim((string) ($this->form['mat_code'] ?? '')))->value('description');

        return Str::limit(trim(implode(' ', array_filter([$pc, $mc]))), 100, '');
    }

    private function loadBatch(?object $row): void
    {
        if ($row === null) {
            $this->items = [['description' => '', 'ref_docs' => '', 'issue_no' => '']];

            return;
        }
        $this->code = $row->batch_code;
        $latest = DB::table('bom_batch_codes')->where('batch_code', $row->batch_code)->pluck('revision_no')->map(fn ($r) => (int) $r)->max();
        $this->items = DB::table('bom_batch_codes')->where('batch_code', $row->batch_code)->where('revision_no', (string) $latest)->orderBy('sno')
            ->get(['description', 'ref_docs', 'issue_no'])->map(fn ($l) => (array) $l)->all();
    }

    private function loadStructure(?object $row): void
    {
        if ($row === null) {
            $this->items = [['child_part_number' => '', 'qty' => 1, 'lead_days' => '']];

            return;
        }
        $column = $this->type === 'trees' ? 'tree_no' : 'cluster_no';
        $this->code = $row->{$column};
        $this->recordId = null; // the whole tree / cluster is modified
        $this->parent = (string) $row->parent_part_number;
        $this->items = DB::table(BomMasters::definition($this->type)['table'])->where($column, $this->code)->orderBy('order_by')
            ->get(['child_part_number', 'qty', 'lead_days'])->map(fn ($i) => ['child_part_number' => $i->child_part_number, 'qty' => (float) $i->qty, 'lead_days' => $i->lead_days])->all();
    }

    /**
     * Record columns plus values kept in `extra` under the old table name.
     *
     * @param  array<string, string>  $extraMap  form field => old column (lower case)
     */
    private function fromRow(object $row, string $source, array $extraMap): array
    {
        $values = array_map(fn ($v) => $v === null ? '' : (string) $v, (array) $row);
        $extra = json_decode((string) $row->extra, true)[$source] ?? [];
        foreach ($extraMap as $field => $column) {
            $values[$field] = (string) ($extra[$column] ?? '');
        }
        foreach (['rspare', 'tooling_pattern_required', 'part_designed', 'rec_spare'] as $bool) {
            if (array_key_exists($bool, $values)) {
                $values[$bool] = $values[$bool] === '1';
            }
        }
        if (isset($values['schedule_drawing']) && $values['schedule_drawing'] !== '') {
            $values['schedule_drawing'] = $values['schedule_drawing'] === '1' ? 'Yes' : 'No';
        }
        if (isset($values['weight']) && $values['weight'] !== '') {
            $values['weight'] = rtrim(rtrim((string) $values['weight'], '0'), '.');
        }
        unset($values['extra'], $values['id'], $values['created_at'], $values['updated_at']);

        return $values;
    }
}

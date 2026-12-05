<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Bom\Services\StandardTableService;
use Modules\Bom\Services\TrimDesignationService;

/** Trim material designations (old TrimMaterialDesignationList and TrimMaterialDesignationCreation). */
class TrimDesignations extends Component
{
    use WithPagination;

    public string $series = '';

    public string $search = '';

    public bool $showForm = false;

    public ?int $editing = null;

    /** @var array<string, mixed> */
    public array $trim = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('bom.std.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['series', 'search'], true)) {
            $this->resetPage();
        }
        if ($property === 'trim.product_series' && ! $this->editing) {
            $this->trim['logic_no'] = app(TrimDesignationService::class)->nextLogicNo((string) $this->trim['product_series']);
        }
    }

    public function create(TrimDesignationService $trims): void
    {
        Gate::authorize('bom.std.edit');
        $this->resetErrorBag();
        $series = $this->series !== '' ? $this->series : '20';
        $this->trim = ['std_spl' => '0', 'part_status' => '1', 'product_series' => $series, 'construction' => '', 'trim_type' => '', 'plug_moc' => '', 'logic_no' => $trims->nextLogicNo($series),
            'plug_stem_con' => '', 'nace' => true, 'soft_seat' => false, 'firesafe' => false, 'laminated' => false, 'matl_form_combination' => '', 'ga_num' => '',
            'materials' => [], 'components' => [], 'remarks' => '', 'spl_remarks' => ''];
        $this->editing = null;
        $this->showForm = true;
        $this->notice = '';
    }

    public function edit(int $id): void
    {
        Gate::authorize('bom.std.edit');
        $this->resetErrorBag();
        $t = DB::table('bom_trim_designations')->find($id) ?? abort(404);
        $this->trim = ['std_spl' => (string) $t->std_spl, 'part_status' => (string) $t->part_status, 'product_series' => $t->product_series, 'construction' => (string) $t->construction,
            'trim_type' => (string) $t->trim_type, 'plug_moc' => (string) $t->plug_moc, 'logic_no' => $t->logic_no, 'plug_stem_con' => (string) $t->plug_stem_con,
            'nace' => (bool) $t->nace, 'soft_seat' => (bool) $t->soft_seat, 'firesafe' => (bool) $t->firesafe, 'laminated' => (bool) $t->laminated,
            'matl_form_combination' => (string) $t->matl_form_combination, 'ga_num' => (string) $t->ga_num, 'materials' => (array) json_decode((string) $t->materials, true),
            'components' => (array) json_decode((string) $t->components, true), 'remarks' => (string) $t->remarks, 'spl_remarks' => (string) $t->spl_remarks];
        $this->editing = $id;
        $this->showForm = true;
        $this->notice = '';
    }

    public function save(TrimDesignationService $trims): void
    {
        Gate::authorize('bom.std.edit');
        $this->resetErrorBag();
        $designation = $trims->save($this->editing, $this->trim, auth()->user());
        $this->notice = "Trim designation {$designation} saved.";
        $this->reset('showForm', 'editing', 'trim');
    }

    public function cancel(): void
    {
        $this->resetErrorBag();
        $this->reset('showForm', 'editing', 'trim');
    }

    public function render(TrimDesignationService $trims): View
    {
        $term = trim($this->search);
        $preview = '';
        if ($this->showForm && ctype_digit((string) ($this->trim['logic_no'] ?? ''))) {
            $t = $this->trim;
            $preview = $trims->designation((string) $t['product_series'], (string) $t['logic_no'],
                $trims->suffix((string) $t['product_series'], (bool) $t['nace'], (bool) $t['soft_seat'], (bool) $t['firesafe'], (bool) $t['laminated'], (string) $t['std_spl'] === '1'));
        }
        $distinct = fn (string $col) => DB::table('bom_trim_designations')->whereNotNull($col)->where($col, '!=', '')->distinct()->orderBy($col)->pluck($col);

        return view('bom::livewire.trim-designations', [
            'rows' => DB::table('bom_trim_designations')->when($this->series !== '', fn ($q) => $q->where('product_series', $this->series))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('designation', 'like', "%{$term}%")->orWhere('components', 'like', "%{$term}%")->orWhere('ga_num', 'like', "%{$term}%")))
                ->orderBy('product_series')->orderBy('designation')->paginate(50),
            'preview' => $preview,
            'grades' => DB::table('bom_reference_values')->where('list', 'material_grade')->where('code', 'like', 'M03-%')->orderBy('code')
                ->get(['code', 'name'])->mapWithKeys(fn ($g) => [substr($g->code, -2) => $g->name])->all(),
            'gaNums' => $distinct('ga_num'),
            'matlForms' => $distinct('matl_form_combination'),
            'statuses' => StandardTableService::STATUSES,
            'cfg' => config('fcc_bom_trim'),
        ]);
    }
}

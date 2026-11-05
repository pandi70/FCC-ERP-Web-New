<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Purchase\Models\Supplier;

/**
 * Supplier evaluation (desktop Supplierevaluation: Pur_supeval, Pur_Supevalscope, Pur_Supevalpoints).
 * Purchase section raises the assessment and its requested scope; the QC section gives the status
 * of each scope line, the method, points and the next assessment date.
 */
class Evaluations extends Component
{
    use WithPagination;

    public const STATUSES = [0 => 'Pending', 1 => 'Approved', 2 => 'Rejected'];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $filter = 'all';      // all | pending | due

    public ?int $editingId = null;

    public bool $editing = false;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<array<string, mixed>> */
    public array $scopes = [];

    /** @var list<array<string, mixed>> */
    public array $points = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('purchase.suppliers.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'filter'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        Gate::authorize('purchase.evaluation.purchase');
        $this->editingId = null;
        $this->form = ['supplier_id' => '', 'assessment_type' => '1', 'request_date' => now()->toDateString(), 'critical' => false, 'method_requested' => '',
            'supply_chain_control' => false, 'po_no' => '', 'agenda' => '', 'frequency' => '', 'process_validation' => '2', 'remarks' => '',
            'status' => '0', 'status_date' => '', 'method' => '', 'next_date' => ''];
        $this->scopes = [['group_code' => '', 'sub_group_code' => '', 'status' => '0', 'grn_no' => '']];
        $this->points = [];
        $this->editing = true;
        $this->resetErrorBag();
    }

    public function edit(int $id): void
    {
        Gate::authorize('purchase.suppliers.view');
        $e = (array) DB::table('pur_evaluations')->find($id);
        $this->editingId = $id;
        $this->form = collect($e)->only(['supplier_id', 'assessment_type', 'request_date', 'critical', 'method_requested', 'supply_chain_control', 'po_no', 'agenda',
            'frequency', 'process_validation', 'remarks', 'status', 'status_date', 'method', 'next_date'])
            ->map(fn ($v, $k) => in_array($k, ['critical', 'supply_chain_control'], true) ? (bool) $v : (string) ($v ?? ''))->all();
        $this->scopes = DB::table('pur_evaluation_scopes')->where('evaluation_id', $id)->get(['group_code', 'sub_group_code', 'status', 'grn_no'])
            ->map(fn ($s) => array_map(fn ($v) => (string) ($v ?? ''), (array) $s))->all();
        $this->points = DB::table('pur_evaluation_points')->where('evaluation_id', $id)->get(['criteria', 'total_points', 'min_points', 'actual_points', 'grn_no', 'document_ok'])
            ->map(fn ($p) => ['criteria' => (string) $p->criteria, 'total_points' => (string) $p->total_points, 'min_points' => (string) $p->min_points,
                'actual_points' => (string) $p->actual_points, 'grn_no' => (string) $p->grn_no, 'document_ok' => (bool) $p->document_ok])->all();
        $this->editing = true;
        $this->resetErrorBag();
    }

    public function addScope(): void
    {
        $this->scopes[] = ['group_code' => '', 'sub_group_code' => '', 'status' => '0', 'grn_no' => ''];
    }

    public function removeScope(int $i): void
    {
        unset($this->scopes[$i]);
        $this->scopes = array_values($this->scopes);
    }

    public function addPoint(): void
    {
        $this->points[] = ['criteria' => '', 'total_points' => '', 'min_points' => '', 'actual_points' => '', 'grn_no' => '', 'document_ok' => false];
    }

    public function removePoint(int $i): void
    {
        unset($this->points[$i]);
        $this->points = array_values($this->points);
    }

    public function save(): void
    {
        $purchase = Gate::allows('purchase.evaluation.purchase');
        $quality = Gate::allows('purchase.evaluation.quality');
        abort_unless($purchase || $quality, 403);
        $methods = DB::table('pur_assessment_methods')->pluck('description', 'code');
        $this->validate([
            'form.supplier_id' => ['required', 'exists:pur_suppliers,id'], 'form.assessment_type' => ['required', 'in:1,2,3'], 'form.request_date' => ['required', 'date'],
            'form.method_requested' => ['required', 'integer'], 'form.po_no' => ['nullable', 'string', 'max:16'], 'form.agenda' => ['nullable', 'integer'],
            'form.frequency' => ['nullable', 'integer'], 'form.process_validation' => ['required', 'in:1,2'], 'form.remarks' => ['nullable', 'string', 'max:300'],
            'form.status' => ['required', 'in:0,1,2'], 'form.status_date' => ['nullable', 'date'], 'form.method' => ['nullable', 'integer'], 'form.next_date' => ['nullable', 'date'],
            'scopes' => ['required', 'array', 'min:1'], 'scopes.*.group_code' => ['required', 'string'], 'scopes.*.sub_group_code' => ['required', 'string'],
            'scopes.*.status' => ['required', 'in:0,1,2'], 'scopes.*.grn_no' => ['nullable', 'string', 'max:12'],
            'points.*.criteria' => ['required', 'integer'], 'points.*.total_points' => ['nullable', 'integer', 'min:0', 'max:255'],
            'points.*.min_points' => ['nullable', 'integer', 'min:0', 'max:255'], 'points.*.actual_points' => ['nullable', 'integer', 'min:0', 'max:255'],
        ], ['scopes.required' => 'Select the requested scope.'], ['form.method_requested' => 'method of assessment requested', 'form.supplier_id' => 'supplier']);

        $f = array_map(fn ($v) => $v === '' ? null : $v, $this->form);
        $errors = [];
        if (str_contains(strtolower((string) ($methods[$f['method_requested']] ?? '')), 'first article') && $f['po_no'] === null) {
            $errors['form.po_no'] = 'Give the PO number for a first article / sample order assessment.';
        }
        $initial = DB::table('pur_evaluations')->where('supplier_id', $f['supplier_id'])->where('assessment_type', 1)->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))->value('number');
        if ((int) $f['assessment_type'] === 1 && $initial) {
            $errors['form.assessment_type'] = "Initial assessment {$initial} is already available for this supplier.";
        } elseif ((int) $f['assessment_type'] !== 1 && ! $initial && ! $this->editingId) {
            $errors['form.assessment_type'] = 'Do the initial assessment of this supplier first.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $by = auth()->user()->empcode ?: auth()->user()->username;
        $purchaseValues = ['supplier_id' => $f['supplier_id'], 'assessment_type' => $f['assessment_type'], 'request_date' => $f['request_date'], 'critical' => (bool) $f['critical'],
            'method_requested' => $f['method_requested'], 'supply_chain_control' => (bool) $f['supply_chain_control'], 'po_no' => $f['po_no'], 'agenda' => $f['agenda'],
            'frequency' => $f['frequency'], 'process_validation' => $f['process_validation'], 'remarks' => $f['remarks'], 'purchase_by' => $by, 'purchase_on' => now()->toDateString()];
        $qualityValues = ['status' => $f['status'], 'status_date' => $f['status_date'] ?? ((int) $f['status'] > 0 ? now()->toDateString() : null), 'method' => $f['method'],
            'next_date' => $f['next_date'], 'next_flag' => $f['next_date'] !== null, 'quality_by' => $by, 'quality_on' => now()->toDateString()];

        $number = Cache::lock('purchase:evaluation-number', 15)->block(10, fn () => DB::transaction(function () use ($purchase, $quality, $purchaseValues, $qualityValues, $f) {
            $values = ($purchase || ! $this->editingId ? $purchaseValues : []) + ($quality ? $qualityValues : []) + ['updated_at' => now()];
            if ($this->editingId) {
                DB::table('pur_evaluations')->where('id', $this->editingId)->update($values);
                $id = $this->editingId;
            } else {
                $values['number'] = $this->nextNumber(Carbon::parse($f['request_date']));
                $id = DB::table('pur_evaluations')->insertGetId($values + $purchaseValues + ['status' => 0, 'created_at' => now()]);
            }
            DB::table('pur_evaluation_scopes')->where('evaluation_id', $id)->delete();
            foreach ($this->scopes as $s) {
                DB::table('pur_evaluation_scopes')->insert(['evaluation_id' => $id, 'group_code' => $s['group_code'], 'sub_group_code' => $s['sub_group_code'],
                    'status' => $quality ? (int) $s['status'] : 0, 'grn_no' => ($s['grn_no'] ?? '') ?: null, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($quality) {
                DB::table('pur_evaluation_points')->where('evaluation_id', $id)->delete();
                foreach ($this->points as $p) {
                    DB::table('pur_evaluation_points')->insert(['evaluation_id' => $id, 'criteria' => (int) $p['criteria'],
                        'total_points' => $p['total_points'] === '' ? null : (int) $p['total_points'], 'min_points' => $p['min_points'] === '' ? null : (int) $p['min_points'],
                        'actual_points' => $p['actual_points'] === '' ? null : (int) $p['actual_points'], 'grn_no' => ($p['grn_no'] ?? '') ?: null,
                        'document_ok' => (bool) $p['document_ok'], 'created_at' => now(), 'updated_at' => now()]);
                }
            }

            return DB::table('pur_evaluations')->where('id', $id)->value('number');
        }));
        $this->editing = false;
        $this->notice = "Supplier evaluation {$number} saved.";
    }

    /** SE + financial year + 5-digit running number (desktop Supplierevaluation line 1038). */
    public function nextNumber(Carbon $date): string
    {
        $fy = $date->month <= 3 ? $date->year - 1 : $date->year;
        $prefix = 'SE'.str_pad((string) ($fy % 100), 2, '0', STR_PAD_LEFT);
        $max = DB::table('pur_evaluations')->where('number', 'like', $prefix.'%')->pluck('number')->map(fn ($n) => (int) substr($n, 4))->max();

        return $prefix.str_pad((string) ((int) $max + 1), 5, '0', STR_PAD_LEFT);
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = DB::table('pur_evaluations')->join('pur_suppliers', 'pur_suppliers.id', '=', 'pur_evaluations.supplier_id')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('pur_evaluations.number', 'like', "%{$term}%")->orWhere('pur_suppliers.name', 'like', "%{$term}%")
                ->orWhere('pur_suppliers.code', 'like', "%{$term}%")))
            ->when($this->filter === 'pending', fn ($q) => $q->where('pur_evaluations.status', 0))
            ->when($this->filter === 'due', fn ($q) => $q->whereNotNull('pur_evaluations.next_date')->where('pur_evaluations.next_date', '<=', now()->addDays(30)->toDateString()))
            ->orderByDesc('pur_evaluations.request_date')->orderByDesc('pur_evaluations.id')
            ->select('pur_evaluations.*', 'pur_suppliers.code as supplier_code', 'pur_suppliers.name as supplier_name')->paginate(25);

        $groups = DB::table('pur_part_groups')->get(['code', 'description'])->sortBy('code', SORT_NATURAL)->pluck('description', 'code')->all();
        $subs = DB::table('pur_part_sub_groups')->get(['group_code', 'code', 'description'])->sortBy('code', SORT_NATURAL)->groupBy('group_code')
            ->map(fn ($g) => $g->pluck('description', 'code')->all())->all();

        return view('purchase::livewire.evaluations', [
            'rows' => $rows, 'groups' => $groups, 'subs' => $subs,
            'methods' => DB::table('pur_assessment_methods')->orderBy('code')->get(),
            'agendas' => DB::table('pur_assessment_agendas')->orderBy('code')->pluck('description', 'code')->all(),
            'suppliers' => $this->editing ? Supplier::orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all() : [],
            'types' => config('fcc_purchase_masters.assessment_types'),
        ]);
    }
}

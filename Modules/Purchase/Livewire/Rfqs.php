<?php

namespace Modules\Purchase\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\Supplier;

/** Request for quotation (desktop RFQ: Pur_RFQMaster, Pur_RFQDetails). */
class Rfqs extends Component
{
    use WithPagination;

    public const TERMS = ['price_basis' => 'Price basis', 'packing' => 'Packing & carriage', 'insurance' => 'Insurance', 'payment_terms' => 'Payment terms',
        'freight' => 'Freight', 'freight_forwarder' => 'Freight forwarder', 'despatch' => 'Dispatch instruction'];

    #[Url(as: 'q')]
    public string $search = '';

    public ?int $editingId = null;

    public bool $editing = false;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<array<string, mixed>> */
    public array $lines = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('purchase.orders.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        Gate::authorize('purchase.orders.create');
        $this->editingId = null;
        $this->form = array_fill_keys(array_keys(self::TERMS), '') + ['supplier_id' => '', 'special_instruction' => '', 'ld_clause' => '', 'notes' => ''];
        $this->lines = [['part_number' => '', 'qty' => '', 'required_date' => '']];
        $this->editing = true;
        $this->resetErrorBag();
    }

    public function edit(int $id): void
    {
        Gate::authorize('purchase.orders.create');
        $rfq = (array) DB::table('pur_rfqs')->find($id);
        $this->editingId = $id;
        $this->form = collect($rfq)->only(array_merge(array_keys(self::TERMS), ['supplier_id', 'special_instruction', 'ld_clause', 'notes']))->map(fn ($v) => (string) ($v ?? ''))->all();
        $this->lines = DB::table('pur_rfq_lines')->where('rfq_id', $id)->orderBy('line_no')->get()
            ->map(fn ($l) => ['part_number' => $l->part_number, 'qty' => (float) $l->qty, 'required_date' => (string) $l->required_date])->all();
        $this->editing = true;
        $this->resetErrorBag();
    }

    /** The supplier's usual terms fill an empty RFQ (desktop Vendorotherdetails). */
    public function updatedFormSupplierId(LookupService $lookups): void
    {
        $s = Supplier::find($this->form['supplier_id'] ?: null);
        if ($s === null || $this->editingId) {
            return;
        }
        $this->form = array_replace($this->form, array_filter([
            'price_basis' => trim(($lookups->name('price_basis', $s->price_basis_id) ?? '').' '.$s->price_basis_location),
            'payment_terms' => $lookups->name('payment_terms', $s->payment_terms_id), 'insurance' => $lookups->name('misc_expense', $s->insurance_id),
            'freight' => $lookups->name('misc_expense', $s->freight_id), 'packing' => $lookups->name('misc_expense', $s->packing_id),
            'freight_forwarder' => $s->freight_forwarder, 'despatch' => $s->despatch_instruction, 'special_instruction' => $s->special_instruction,
        ]));
    }

    public function addLine(): void
    {
        $this->lines[] = ['part_number' => '', 'qty' => '', 'required_date' => ''];
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    public function save(): void
    {
        Gate::authorize('purchase.orders.create');
        $rules = ['form.supplier_id' => ['required', 'exists:pur_suppliers,id'], 'form.special_instruction' => ['nullable', 'string', 'max:150'],
            'form.ld_clause' => ['nullable', 'string', 'max:150'], 'form.notes' => ['nullable', 'string', 'max:300'],
            'lines' => ['required', 'array', 'min:1', 'max:'.config('fcc_purchase.max_lines')], 'lines.*.part_number' => ['required', 'string', 'max:60'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'], 'lines.*.required_date' => ['nullable', 'date']];
        foreach (array_keys(self::TERMS) as $t) {
            $rules["form.{$t}"] = ['nullable', 'string', 'max:60'];
        }
        $this->validate($rules, [], ['form.supplier_id' => 'supplier', 'lines.*.part_number' => 'part number', 'lines.*.qty' => 'quantity']);
        $known = DB::table('bom_part_numbers')->whereIn('part_number', array_map(fn ($l) => trim($l['part_number']), $this->lines))->pluck('part_number')->flip();
        foreach ($this->lines as $i => $l) {
            if (! isset($known[trim($l['part_number'])])) {
                throw ValidationException::withMessages(["lines.{$i}.part_number" => 'Not in the part number master.']);
            }
        }

        $values = array_map(fn ($v) => $v === '' ? null : $v, $this->form) + ['updated_at' => now()];
        $number = Cache::lock('purchase:rfq-number', 15)->block(10, fn () => DB::transaction(function () use ($values) {
            if ($this->editingId) {
                DB::table('pur_rfqs')->where('id', $this->editingId)->update($values);
                $id = $this->editingId;
            } else {
                $id = DB::table('pur_rfqs')->insertGetId($values + ['unit' => app(UnitContext::class)->id(), 'number' => $this->nextNumber(), 'rfq_date' => now()->toDateString(),
                    'raised_by' => auth()->user()->empcode ?: auth()->user()->username, 'created_at' => now()]);
            }
            DB::table('pur_rfq_lines')->where('rfq_id', $id)->delete();
            foreach (array_values($this->lines) as $n => $l) {
                DB::table('pur_rfq_lines')->insert(['rfq_id' => $id, 'line_no' => $n + 1, 'part_number' => trim($l['part_number']), 'qty' => $l['qty'],
                    'required_date' => ($l['required_date'] ?? '') ?: null, 'created_at' => now(), 'updated_at' => now()]);
            }

            return DB::table('pur_rfqs')->where('id', $id)->value('number');
        }));
        $this->editing = false;
        $this->notice = "RFQ {$number} saved.";
    }

    /** RFQ + yymmdd + 2-digit running number for the day (desktop RFQ.cs). */
    public function nextNumber(): string
    {
        $prefix = 'RFQ'.now()->format('ymd');
        $max = DB::table('pur_rfqs')->where('number', 'like', $prefix.'%')->pluck('number')->map(fn ($n) => (int) substr($n, 9))->max();

        return $prefix.str_pad((string) ((int) $max + 1), 2, '0', STR_PAD_LEFT);
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = DB::table('pur_rfqs')->join('pur_suppliers', 'pur_suppliers.id', '=', 'pur_rfqs.supplier_id')
            ->where('pur_rfqs.unit', app(UnitContext::class)->id())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('pur_rfqs.number', 'like', "%{$term}%")->orWhere('pur_suppliers.name', 'like', "%{$term}%")))
            ->orderByDesc('pur_rfqs.id')->select('pur_rfqs.*', 'pur_suppliers.code as supplier_code', 'pur_suppliers.name as supplier_name')
            ->selectSub(DB::table('pur_rfq_lines')->selectRaw('count(*)')->whereColumn('rfq_id', 'pur_rfqs.id'), 'line_count')->paginate(25);
        $parts = $this->editing ? DB::table('bom_part_numbers')->whereIn('part_number', array_filter(array_map(fn ($l) => trim((string) $l['part_number']), $this->lines)))->pluck('description', 'part_number') : collect();

        return view('purchase::livewire.rfqs', [
            'rows' => $rows, 'parts' => $parts,
            'suppliers' => $this->editing ? Supplier::orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all() : [],
        ]);
    }
}

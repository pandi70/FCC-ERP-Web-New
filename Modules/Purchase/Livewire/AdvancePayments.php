<?php

namespace Modules\Purchase\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Purchase\Models\PurchaseOrder;

/**
 * Advance payment request and approval (desktop AdvancePayment: Pur_Advrequest, Pur_Advrequestaddpayment):
 * request against a PO -> function head approval -> accounts head approval -> payments.
 */
class AdvancePayments extends Component
{
    use WithPagination;

    #[Url]
    public string $filter = 'all';   // all | hod | accounts | payment | paid

    #[Url(as: 'q')]
    public string $search = '';

    public ?int $openId = null;

    public bool $creating = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $remarks = '';

    /** @var array<string, mixed> */
    public array $payment = ['payment_date' => '', 'reference' => '', 'amount' => ''];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('purchase.orders.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['filter', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        Gate::authorize('purchase.orders.create');
        $this->creating = true;
        $this->openId = null;
        $this->form = ['po_no' => '', 'basic_amount' => '', 'other_amount' => '0', 'tax_amount' => '0', 'advance_amount' => '', 'proforma_no' => '', 'proforma_date' => '', 'remarks' => ''];
        $this->resetErrorBag();
    }

    /** Selecting the PO brings its basic value (desktop "PO Basic Total"). */
    public function updatedFormPoNo(): void
    {
        $po = $this->po(trim((string) $this->form['po_no']));
        if ($po) {
            $this->form['basic_amount'] = (string) $po->total_value;
        }
    }

    public function save(): void
    {
        Gate::authorize('purchase.orders.create');
        $money = ['nullable', 'numeric', 'min:0'];
        $this->validate(['form.po_no' => ['required', 'string'], 'form.basic_amount' => ['required', 'numeric', 'min:0'], 'form.other_amount' => $money, 'form.tax_amount' => $money,
            'form.advance_amount' => ['required', 'numeric', 'gt:0'], 'form.proforma_no' => ['nullable', 'string', 'max:30'], 'form.proforma_date' => ['nullable', 'date'],
            'form.remarks' => ['nullable', 'string', 'max:100']], [], ['form.po_no' => 'PO number', 'form.advance_amount' => 'total advance requested']);
        $po = $this->po(trim($this->form['po_no']));
        if ($po === null) {
            throw ValidationException::withMessages(['form.po_no' => 'Choose an approved, open PO.']);
        }
        $f = array_map(fn ($v) => $v === '' ? null : $v, $this->form);
        $number = Cache::lock('purchase:advance-number', 15)->block(10, function () use ($f, $po) {
            $number = $this->nextNumber(now());
            DB::table('pur_advance_requests')->insert(['unit' => $po->unit, 'number' => $number, 'request_date' => now()->toDateString(), 'po_no' => $po->po_no,
                'basic_amount' => $f['basic_amount'], 'other_amount' => $f['other_amount'] ?? 0, 'tax_amount' => $f['tax_amount'] ?? 0, 'advance_amount' => $f['advance_amount'],
                'proforma_no' => $f['proforma_no'], 'proforma_date' => $f['proforma_date'], 'remarks' => $f['remarks'],
                'requested_by' => auth()->user()->empcode ?: auth()->user()->username, 'created_at' => now(), 'updated_at' => now()]);

            return $number;
        });
        $this->creating = false;
        $this->notice = "Advance request {$number} raised for function head approval.";
    }

    public function open(int $id): void
    {
        $this->openId = $this->openId === $id ? null : $id;
        $this->creating = false;
        $this->remarks = '';
        $this->payment = ['payment_date' => now()->toDateString(), 'reference' => '', 'amount' => ''];
        $this->resetErrorBag();
    }

    /** Function head (1) or accounts head (2) decision: approve or reject. */
    public function decide(string $stage, bool $approve): void
    {
        $request = $this->request();
        $by = auth()->user()->empcode ?: auth()->user()->username;
        if ($stage === 'hod') {
            Gate::authorize('purchase.advance.hod');
            abort_unless($request->hod_status === null, 422);
            $values = ['hod_status' => $approve ? 1 : 2, 'hod_by' => $by, 'hod_on' => now()->toDateString(), 'hod_remarks' => trim($this->remarks) ?: null];
        } else {
            Gate::authorize('purchase.advance.accounts');
            if ($request->hod_status !== 1 || $request->accounts_status !== null) {
                throw ValidationException::withMessages(['remarks' => 'Function head approval is needed first.']);
            }
            $values = ['accounts_status' => $approve ? 1 : 2, 'accounts_by' => $by, 'accounts_on' => now()->toDateString(), 'accounts_remarks' => trim($this->remarks) ?: null];
        }
        DB::table('pur_advance_requests')->where('id', $request->id)->update($values + ['updated_at' => now()]);
        $this->notice = "Advance request {$request->number} ".($approve ? 'approved' : 'rejected').'.';
        $this->remarks = '';
    }

    public function addPayment(): void
    {
        Gate::authorize('purchase.advance.accounts');
        $request = $this->request();
        $this->validate(['payment.payment_date' => ['required', 'date'], 'payment.reference' => ['required', 'string', 'max:30'], 'payment.amount' => ['required', 'numeric', 'gt:0']],
            [], ['payment.reference' => 'payment ref no', 'payment.amount' => 'payment amount']);
        $paid = (float) DB::table('pur_advance_payments')->where('request_id', $request->id)->sum('amount');
        if ($request->accounts_status !== 1) {
            throw ValidationException::withMessages(['payment.amount' => 'Accounts head approval is needed before payment.']);
        }
        if ($paid + (float) $this->payment['amount'] > (float) $request->advance_amount + 0.001) {
            throw ValidationException::withMessages(['payment.amount' => 'Payments would exceed the advance requested ('.number_format((float) $request->advance_amount, 2).').']);
        }
        DB::table('pur_advance_payments')->insert(['request_id' => $request->id, 'payment_date' => $this->payment['payment_date'], 'reference' => $this->payment['reference'],
            'amount' => $this->payment['amount'], 'entered_by' => auth()->user()->empcode ?: auth()->user()->username, 'created_at' => now(), 'updated_at' => now()]);
        $this->notice = 'Payment added.';
        $this->payment = ['payment_date' => now()->toDateString(), 'reference' => '', 'amount' => ''];
    }

    /** AD + financial year + 5-digit running number (desktop AdvancePayment line 562). */
    public function nextNumber(Carbon $date): string
    {
        $fy = $date->month <= 3 ? $date->year - 1 : $date->year;
        $prefix = 'AD'.str_pad((string) ($fy % 100), 2, '0', STR_PAD_LEFT);
        $max = DB::table('pur_advance_requests')->where('number', 'like', $prefix.'%')->pluck('number')->map(fn ($n) => (int) substr($n, 4))->max();

        return $prefix.str_pad((string) ((int) $max + 1), 5, '0', STR_PAD_LEFT);
    }

    public function render(): View
    {
        $paid = DB::table('pur_advance_payments')->selectRaw('request_id, SUM(amount) as paid')->groupBy('request_id');
        $term = trim($this->search);
        $rows = DB::table('pur_advance_requests as a')
            ->leftJoin('pur_orders as o', 'o.po_no', '=', 'a.po_no')->leftJoin('pur_suppliers as s', 's.id', '=', 'o.supplier_id')
            ->leftJoinSub($paid, 'p', 'p.request_id', '=', 'a.id')
            ->where('a.unit', app(UnitContext::class)->id())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('a.number', 'like', "%{$term}%")->orWhere('a.po_no', 'like', "%{$term}%")->orWhere('s.name', 'like', "%{$term}%")))
            ->when($this->filter === 'hod', fn ($q) => $q->whereNull('a.hod_status'))
            ->when($this->filter === 'accounts', fn ($q) => $q->where('a.hod_status', 1)->whereNull('a.accounts_status'))
            ->when($this->filter === 'payment', fn ($q) => $q->where('a.accounts_status', 1)->whereRaw('COALESCE(p.paid, 0) < a.advance_amount'))
            ->when($this->filter === 'paid', fn ($q) => $q->whereRaw('COALESCE(p.paid, 0) >= a.advance_amount'))
            ->orderByDesc('a.request_date')->orderByDesc('a.id')
            ->select('a.*', 's.code as supplier_code', 's.name as supplier_name', DB::raw('COALESCE(p.paid, 0) as paid'))->paginate(25);

        return view('purchase::livewire.advance-payments', [
            'rows' => $rows,
            'payments' => $this->openId ? DB::table('pur_advance_payments')->where('request_id', $this->openId)->orderBy('payment_date')->get() : collect(),
            'poRow' => $this->creating && ($this->form['po_no'] ?? '') !== '' ? $this->po(trim($this->form['po_no'])) : null,
        ]);
    }

    private function po(string $no): ?PurchaseOrder
    {
        return PurchaseOrder::query()->inCurrentUnit()->with('supplier:id,code,name')->where('po_no', $no)->where('status', 'open')
            ->whereIn('approval_status', [PurchaseOrder::APPROVED, PurchaseOrder::SENT])->first();
    }

    private function request(): object
    {
        return DB::table('pur_advance_requests')->where('unit', app(UnitContext::class)->id())->find($this->openId) ?? abort(404);
    }
}

<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Stores\Services\IssueService;

/** Issue slip (desktop Assembly Issue): open issue orders, what to issue from stock, and the slips raised. */
class IssueSlips extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'order')]
    public string $issNo = '';

    /** @var array<string, string> */
    public array $form = [];

    /** @var array<int|string, mixed> order line id => quantity */
    public array $qty = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('stores.view');
        $this->form = ['issue_date' => now()->toDateString(), 'issued_to_code' => '', 'remarks' => ''];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function open(string $issNo): void
    {
        $this->issNo = $issNo;
        $this->qty = [];
        $this->resetErrorBag();
    }

    public function issueAll(): void
    {
        foreach ($this->pending() as $l) {
            $this->qty[$l->id] = min((float) $l->required - (float) $l->issued, max(0, (float) $l->on_hand));
        }
    }

    public function save(IssueService $service): void
    {
        Gate::authorize('stores.issue');
        abort_unless(DB::table('str_issue_orders')->where('iss_no', $this->issNo)->where('unit', app(UnitContext::class)->id())->exists(), 404);
        $this->validate(['form.issue_date' => ['required', 'date'], 'form.issued_to_code' => ['required', 'string', 'max:20'], 'form.remarks' => ['nullable', 'string', 'max:300'], 'qty.*' => ['nullable', 'numeric', 'min:0']],
            ['form.issued_to_code.required' => 'Issued to is empty. Kindly check.'], ['form.issue_date' => 'issue date', 'qty.*' => 'quantity']);
        $slip = $service->issue($this->issNo, $this->form, $this->qty, auth()->user());
        $this->qty = [];
        $this->notice = "Issue slip {$slip->issue_no} saved.";
    }

    public function requestKit(string $issNo, IssueService $service): void
    {
        Gate::authorize('stores.kit');
        abort_unless(DB::table('str_issue_orders')->where('iss_no', $issNo)->where('unit', app(UnitContext::class)->id())->exists(), 404);
        $service->requestKit($issNo, auth()->user());
        $this->notice = "Kit requested for {$issNo}.";
    }

    public function reverse(string $issNo, IssueService $service): void
    {
        Gate::authorize('stores.assembly-order');
        abort_unless(DB::table('str_issue_orders')->where('iss_no', $issNo)->where('unit', app(UnitContext::class)->id())->exists(), 404);
        $service->reverseOrder($issNo, auth()->user());
        $this->issNo = '';
        $this->notice = "Assembly order {$issNo} is reversed. The BOM can be ordered again.";
    }

    private function pending()
    {
        return DB::table('str_issue_order_lines as l')->leftJoin('str_stock as s', fn ($j) => $j->on('s.part_number', '=', 'l.part_number')->where('s.unit', app(UnitContext::class)->id()))
            ->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'l.part_number')->where('l.iss_no', $this->issNo)->whereRaw('l.qty_required - l.qty_issued > 0.0005')->orderBy('l.sno')
            ->get(['l.id', 'l.sno', 'l.part_number', 'l.qty_required as required', 'l.qty_issued as issued', 'l.qty_rejected as rejected', 's.on_hand', 'p.description', 'p.uom']);
    }

    public function render(): View
    {
        $unit = app(UnitContext::class)->id();
        $term = trim($this->search);
        $orders = DB::table('str_issue_orders as o')->where('o.unit', $unit)->where('o.completed', '!=', IssueService::CANCELLED)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('o.iss_no', 'like', "%{$term}%")->orWhere('o.serial_no', 'like', "%{$term}%")->orWhere('o.order_no', 'like', "%{$term}%")))
            ->selectRaw('o.*, (SELECT COUNT(*) FROM str_issue_order_lines l WHERE l.iss_no = o.iss_no) as line_count, (SELECT COUNT(*) FROM str_issue_order_lines l WHERE l.iss_no = o.iss_no AND l.qty_required - l.qty_issued > 0.0005) as open_lines')
            ->orderByDesc('open_lines')->orderByDesc('o.id')->paginate(15);

        $order = $this->issNo === '' ? null : DB::table('str_issue_orders')->where('unit', $unit)->where('iss_no', $this->issNo)->first();

        return view('stores::livewire.issue-slips', [
            'orders' => $orders, 'order' => $order, 'lines' => $order ? $this->pending() : collect(),
            'slips' => $order ? DB::table('str_issues')->where('iss_no', $order->iss_no)->orderByDesc('id')->get() : collect(),
            'employees' => DB::table('employees')->where('resigned', false)->orderBy('name')->pluck('name', 'empcode')->all(),
        ]);
    }
}

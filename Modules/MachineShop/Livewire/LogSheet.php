<?php

namespace Modules\MachineShop\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\MachineShop\Services\ShopOrderService;

/** Daily Production Log Sheet: what each operator did, which updates the shop order. */
class LogSheet extends Component
{
    use WithPagination;

    #[Url(as: 'order')]
    public string $orderNo = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('machineshop.view');
        $this->blank();
    }

    private function blank(): void
    {
        $this->form = ['log_date' => now()->toDateString(), 'shift' => 'G', 'operator_code' => $this->form['operator_code'] ?? '', 'seq' => '', 'op_qty' => '', 'acc_qty' => '', 'rw_qty' => '', 'rej_qty' => '', 'not_completed_qty' => '', 'start_at' => '', 'end_at' => '', 'setting_min' => '', 'breakdown_min' => '', 'rework' => false, 'remarks' => ''];
    }

    private function order(): ?object
    {
        return trim($this->orderNo) === '' ? null : DB::table('ms_shop_orders')->where('unit', app(UnitContext::class)->id())->where('order_no', trim($this->orderNo))->first();
    }

    public function save(ShopOrderService $service): void
    {
        Gate::authorize('machineshop.log');
        $this->validate(['form.log_date' => ['required', 'date'], 'form.seq' => ['required', 'integer'], 'form.op_qty' => ['required', 'numeric'], 'form.remarks' => ['nullable', 'string', 'max:300']], [], ['form.log_date' => 'date', 'form.seq' => 'operation', 'form.op_qty' => 'operation quantity']);
        $service->log(app(UnitContext::class)->id(), $this->form + ['order_no' => $this->orderNo], auth()->user());
        $this->blank();
        $this->notice = 'Record updated: the shop order is updated.';
    }

    public function render(ShopOrderService $service): View
    {
        $order = $this->order();
        $steps = $order ? DB::table('ms_order_operations as r')->leftJoin('ms_operations as o', 'o.code', '=', 'r.op_code')->leftJoin('ms_machines as m', 'm.code', '=', 'r.machine_code')->where('r.order_id', $order->id)->orderBy('r.sno')->get(['r.sno', 'o.name as op', 'm.name as machine'])
            ->map(function ($s) use ($order, $service) {
                $s->pending = $service->pendingAt($order, $s->sno);

                return $s;
            }) : collect();

        return view('machineshop::livewire.log-sheet', ['order' => $order, 'steps' => $steps, 'employees' => DB::table('employees')->where('resigned', false)->orderBy('name')->pluck('name', 'empcode')->all(),
            'rows' => DB::table('ms_log_sheet')->where('unit', app(UnitContext::class)->id())->when($order, fn ($q) => $q->where('order_no', $order->order_no))->orderByDesc('log_date')->orderByDesc('id')->paginate(25)]);
    }
}

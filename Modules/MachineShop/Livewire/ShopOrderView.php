<?php

namespace Modules\MachineShop\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Json;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\MachineShop\Services\ShopOrderService;
use Modules\Stores\Services\PartSearch;

/** One shop order, every step on one page, one section below the other. */
class ShopOrderView extends Component
{
    #[Locked]
    public int $orderId;

    /** @var array<string, mixed> */
    public array $accept = [];

    /** @var list<array<string, mixed>> */
    public array $materials = [];

    public string $issueDate = '';

    /** @var array<int|string, array<string, mixed>> */
    public array $issue = [];

    /** @var list<array<string, mixed>> */
    public array $routing = [];

    /** @var array<string, mixed> */
    public array $sub = [];

    /** @var array<string, mixed> */
    public array $cancel = [];

    /** @var array<string, mixed> */
    public array $wps = [];

    /** @var array<int|string, array<string, mixed>> */
    public array $qa = [];

    public string $notice = '';

    public function mount(int $orderId): void
    {
        Gate::authorize('machineshop.view');
        $this->orderId = $orderId;
        $this->loadOrder();
    }

    private function row(): object
    {
        return DB::table('ms_shop_orders')->where('id', $this->orderId)->where('unit', app(UnitContext::class)->id())->first() ?? abort(404);
    }

    private function loadOrder(): void
    {
        $o = $this->row();
        $today = now()->toDateString();
        $this->accept = ['exp_date' => $o->exp_date ?: $today, 'engineering' => (bool) $o->eng_required];
        $lines = DB::table('ms_order_materials')->where('order_id', $o->id)->orderBy('sno')->get();
        $this->materials = $lines->map(fn ($m) => ['part_number' => $m->part_number, 'qty' => (float) $m->qty])->all() ?: [['part_number' => '', 'qty' => '']];
        $this->issue = $lines->mapWithKeys(fn ($m) => [$m->id => ['qty' => (float) $m->qty, 'heat_no' => (string) $m->heat_no]])->all();
        $this->issueDate = $today;
        $this->routing = DB::table('ms_order_operations')->where('order_id', $o->id)->orderBy('sno')->get()->map(fn ($r) => ['op_code' => $r->op_code, 'machine_code' => $r->machine_code, 'run_time' => (float) $r->run_time, 'set_time' => (float) $r->set_time])->all();
        $this->sub = ['qty' => (float) $o->sc_qty ?: '', 'from_seq' => (string) $o->sc_from_seq, 'to_seq' => (string) $o->sc_to_seq, 'req_date' => (string) $o->sc_req_date];
        $this->cancel = ['reason_id' => (string) $o->cancel_reason_id, 'date' => $today, 'remarks' => (string) $o->cancel_remarks];
        $this->wps = ['joint' => (string) $o->joint_wps_id, 'overlay' => (string) $o->overlay_wps_id];
        $this->qa = DB::table('ms_op_entries')->where('order_id', $o->id)->get()->mapWithKeys(fn ($e) => [$e->id => ['acc' => (float) $e->acc_qty, 'rw' => (float) $e->rw_qty, 'rej' => (float) $e->rej_qty]])->all();
    }

    private function done(string $message): void
    {
        $this->loadOrder();
        $this->notice = $message;
    }

    #[Json]
    public function searchParts(string $term, string $by = 'number'): array
    {
        return app(PartSearch::class)->search($term, $by);
    }

    public function addMaterial(): void
    {
        $this->materials[] = ['part_number' => '', 'qty' => ''];
    }

    public function addOperation(): void
    {
        $this->routing[] = ['op_code' => '', 'machine_code' => '', 'run_time' => '', 'set_time' => ''];
    }

    public function removeOperation(int $i): void
    {
        unset($this->routing[$i]);
        $this->routing = array_values($this->routing);
    }

    public function saveAccept(ShopOrderService $s): void
    {
        Gate::authorize('machineshop.order');
        $this->validate(['accept.exp_date' => ['required', 'date']], [], ['accept.exp_date' => 'expected date']);
        $s->accept($this->row()->id, $this->accept['exp_date'], (bool) $this->accept['engineering'], auth()->user());
        $this->done('Production update saved.');
    }

    public function saveEngineering(ShopOrderService $s): void
    {
        Gate::authorize('machineshop.engineering');
        $s->engineering($this->row()->id, $this->materials, auth()->user());
        $this->done('Engineering advice saved.');
    }

    public function saveIssue(ShopOrderService $s): void
    {
        Gate::authorize('stores.issue');
        $this->validate(['issueDate' => ['required', 'date'], 'issue.*.qty' => ['nullable', 'numeric', 'min:0']], [], ['issueDate' => 'issue date', 'issue.*.qty' => 'quantity']);
        $s->issue($this->row()->id, $this->issueDate, $this->issue, auth()->user());
        $this->done('Store issue updated successfully.');
    }

    public function saveRouting(ShopOrderService $s): void
    {
        Gate::authorize('machineshop.order');
        $s->saveRouting($this->row()->id, $this->routing, auth()->user());
        $this->done('Operation master updated successfully.');
    }

    public function saveQa(int $entryId, ShopOrderService $s): void
    {
        Gate::authorize('machineshop.quality');
        abort_unless(DB::table('ms_op_entries')->where('id', $entryId)->where('order_id', $this->row()->id)->exists(), 404);
        $q = $this->qa[$entryId] ?? [];
        $s->quality($entryId, (float) ($q['acc'] ?? 0), (float) ($q['rw'] ?? 0), (float) ($q['rej'] ?? 0), auth()->user());
        $this->done('Quality details updated successfully.');
    }

    public function saveSubcontract(ShopOrderService $s): void
    {
        Gate::authorize('machineshop.order');
        $s->requestSubcontract($this->row()->id, $this->sub, auth()->user());
        $this->done('Order is updated.');
    }

    public function dropSubcontract(ShopOrderService $s): void
    {
        Gate::authorize('machineshop.order');
        $s->cancelSubcontract($this->row()->id);
        $this->done('Sub contract request is cancelled.');
    }

    public function saveWps(): void
    {
        Gate::authorize('machineshop.order');
        DB::table('ms_shop_orders')->where('id', $this->row()->id)->update(['joint_wps_id' => ($this->wps['joint'] ?? '') ?: null, 'overlay_wps_id' => ($this->wps['overlay'] ?? '') ?: null, 'updated_at' => now()]);
        $this->done('WPS mapping saved.');
    }

    public function saveCancel(ShopOrderService $s): void
    {
        Gate::authorize('machineshop.order');
        $this->validate(['cancel.date' => ['required', 'date'], 'cancel.remarks' => ['nullable', 'string', 'max:300']], [], ['cancel.date' => 'date']);
        $s->cancel($this->row()->id, (int) $this->cancel['reason_id'], $this->cancel['date'], $this->cancel['remarks'], auth()->user());
        $this->done('Order cancellation saved.');
    }

    public function storesCancel(ShopOrderService $s): void
    {
        Gate::authorize('stores.issue');
        $s->storesCancel($this->row()->id, $this->cancel['date'], auth()->user());
        $this->done('Order cancelled: material is back in stock.');
    }

    public function render(): View
    {
        $o = $this->row();

        return view('machineshop::livewire.shop-order-view', [
            'o' => $o, 'part' => DB::table('bom_part_numbers')->where('part_number', $o->part_number)->value('description'),
            'lines' => DB::table('ms_order_materials as m')->leftJoin('str_stock as s', fn ($j) => $j->on('s.part_number', '=', 'm.part_number')->where('s.unit', $o->unit))->where('m.order_id', $o->id)->orderBy('m.sno')->get(['m.*', 's.on_hand']),
            'operations' => DB::table('ms_operations')->orderBy('name')->pluck('name', 'code')->all(), 'machines' => DB::table('ms_machines')->where('inactive', false)->orderBy('name')->pluck('name', 'code')->all(),
            'route' => DB::table('ms_order_operations')->where('order_id', $o->id)->orderBy('sno')->get(), 'entries' => DB::table('ms_op_entries')->where('order_id', $o->id)->orderBy('seq')->orderBy('id')->get(),
            'srns' => DB::table('ms_srns')->where('order_no', $o->order_no)->orderBy('id')->get(), 'reasons' => DB::table('ms_cancel_reasons')->orderBy('reason')->pluck('reason', 'id')->all(),
            'purchaseOrders' => DB::table('pur_orders')->where('shop_order_no', $o->order_no)->where('status', 'open')->get(['id', 'po_no']),
            'docs' => DB::table('ms_wps_docs')->where('active', true)->orderBy('wps_number')->pluck('wps_number', 'id')->all(),
        ]);
    }
}

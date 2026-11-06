<?php

namespace Modules\Stores\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Stores\Services\DcService;

/** One DC, its reconciliation (what came back) and the e-way bill number. */
class DcView extends Component
{
    #[Locked]
    public int $dcId;

    /** @var array<string, string> */
    public array $form = [];

    /** @var array<int|string, mixed> */
    public array $qty = [];

    public string $eway = '';

    public string $notice = '';

    public function mount(int $dcId): void
    {
        Gate::authorize('stores.view');
        $this->dcId = $dcId;
        $this->eway = (string) DB::table('str_dcs')->where('id', $dcId)->value('eway_bill_no');
        $this->form = ['ret_date' => now()->toDateString(), 'supplier_dc_no' => '', 'supplier_dc_date' => '', 'reason' => '', 'transporter_id' => '', 'lr_no' => ''];
    }

    public function receive(DcService $service): void
    {
        Gate::authorize('stores.dc');
        $this->validate(['form.ret_date' => ['required', 'date'], 'form.supplier_dc_no' => ['required', 'string', 'max:40'], 'form.reason' => ['nullable', 'string', 'max:200'], 'qty.*' => ['nullable', 'numeric', 'min:0']],
            ['form.supplier_dc_no.required' => 'Invalid supplier DC number.'], ['form.ret_date' => 'return date', 'qty.*' => 'quantity']);
        $ret = $service->receiveBack($this->dcId, $this->form, $this->qty, auth()->user());
        $this->qty = [];
        $this->form['supplier_dc_no'] = $this->form['reason'] = '';
        $this->notice = "Return {$ret->ret_no} saved.";
    }

    public function saveEway(DcService $service): void
    {
        Gate::authorize('stores.dc');
        $service->setEwayBill($this->dcId, $this->eway);
        $this->notice = 'E-way bill number saved.';
    }

    public function render(): View
    {
        return view('stores::livewire.dc-view', [
            'd' => DB::table('str_dcs')->find($this->dcId), 'types' => DcService::TYPES,
            'lines' => DB::table('str_dc_lines')->where('dc_id', $this->dcId)->orderBy('sno')->get(), 'returns' => DB::table('str_dc_returns')->where('dc_id', $this->dcId)->orderByDesc('id')->get(),
            'transporters' => DB::table('str_transporters')->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }
}

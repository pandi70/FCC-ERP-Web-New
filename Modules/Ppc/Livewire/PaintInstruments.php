<?php

namespace Modules\Ppc\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Ppc\Services\PpcService;

/** Paint Instrument Details (desktop PaintInstDetails): the instruments used for painting, one plan a month. */
class PaintInstruments extends Component
{
    public ?int $planId = null;

    public string $date = '';

    /** @var list<array<string, string>> */
    public array $lines = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('ppc.view');
        $this->date = now()->toDateString();
    }

    public function addLine(): void
    {
        $this->lines[] = ['inst_type' => '', 'equipment' => '', 'calibrated_on' => '', 'due_on' => ''];
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    public function edit(int $id): void
    {
        Gate::authorize('ppc.paint');
        $plan = DB::table('ppc_paint_instruments')->find($id);
        $this->planId = $id;
        $this->date = $plan->pi_date;
        $this->lines = DB::table('ppc_paint_instrument_lines')->where('plan_id', $id)->get(['inst_type', 'equipment', 'calibrated_on', 'due_on'])->map(fn ($l) => (array) $l)->all();
    }

    public function save(PpcService $ppc): void
    {
        Gate::authorize('ppc.paint');
        $this->resetErrorBag();
        $no = $ppc->saveInstruments($this->planId, $this->date, $this->lines, auth()->user()->empcode ?: auth()->user()->username);
        $this->reset('planId', 'lines');
        $this->date = now()->toDateString();
        $this->notice = "{$no} saved.";
    }

    public function render(): View
    {
        return view('ppc::livewire.paint-instruments', [
            'types' => DB::table('ppc_inst_types')->orderBy('code')->pluck('description', 'code')->all(),
            'plans' => DB::table('ppc_paint_instruments as p')->leftJoin('ppc_paint_instrument_lines as l', 'l.plan_id', '=', 'p.id')->groupBy('p.id', 'p.pi_no', 'p.pi_date')->orderByDesc('p.pi_date')->limit(36)->selectRaw('p.id, p.pi_no, p.pi_date, COUNT(l.id) as instruments')->get(),
        ]);
    }
}

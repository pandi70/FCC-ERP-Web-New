<?php

namespace Modules\Mrp\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Mrp\Services\MrpRunner;

/** The last MRP run and a button to run it now. */
class MrpDashboard extends Component
{
    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('mrp.view');
    }

    public function runNow(MrpRunner $runner): void
    {
        Gate::authorize('mrp.run');
        $user = auth()->user();
        $run = $runner->run(app(UnitContext::class)->id(), $user->empcode ?: $user->username);
        $this->notice = "MRP finished: {$run->serials} serials, ".number_format($run->indent_parts).' parts to indent.';
    }

    public function render(): View
    {
        $unit = app(UnitContext::class)->id();
        $sums = DB::table('mrp_shortages')->where('unit', $unit)->selectRaw('SUM(shortage > 0) as rows_short, SUM(to_order > 0) as rows_order, SUM(allocated) as allocated, SUM(inspection_qty) as inspection, SUM(ordered_qty) as ordered, SUM(to_order) as to_order')->first();

        return view('mrp::livewire.dashboard', ['runs' => DB::table('mrp_runs')->where('unit', $unit)->orderByDesc('id')->limit(10)->get(), 'sums' => $sums]);
    }
}

<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Stores\Models\Grn;
use Modules\Stores\Services\MonthEndService;
use Modules\Stores\Services\StockService;

/** Store Stock Closing (desktop StoremonthendStockclosing, Nonmoving): closes the open month so the next one can start. */
class StockClosing extends Component
{
    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('stores.close');
    }

    public function close(StockService $stock, MonthEndService $monthEnd): void
    {
        Gate::authorize('stores.close');
        $this->resetErrorBag();
        $unit = app(UnitContext::class)->id();
        $open = $stock->openMonth($unit);
        $next = $monthEnd->closeStock($unit, auth()->user()->empcode ?: auth()->user()->username);
        $this->notice = $open->format('M Y').' closed. Stock documents are now entered in '.$next->format('M Y').'. Run the value closing when the month\'s values are in.';
    }

    public function render(StockService $stock, MonthEndService $monthEnd): View
    {
        $unit = app(UnitContext::class)->id();
        $open = $stock->openMonth($unit);
        $range = [$open->toDateString(), $open->copy()->endOfMonth()->toDateString()];

        return view('stores::livewire.stock-closing', [
            'open' => $open,
            'grns' => Grn::query()->inCurrentUnit()->whereBetween('grn_date', $range)->count(),
            'awaiting' => Grn::query()->inCurrentUnit()->where('status', Grn::AWAITING_QA)->count(),
            'moves' => DB::table('str_stock_movements')->where('unit', $unit)->whereBetween('moved_on', $range)->where('type', '!=', 'opening')->selectRaw('COUNT(*) as n, SUM(qty_in) as qin, SUM(qty_out) as qout')->first(),
            'overdue' => $monthEnd->overdueDcs($unit),
            'unproved' => $monthEnd->unproved($unit),
            'over' => $open->copy()->addMonthNoOverflow()->lte(now()),
            'closings' => DB::table('str_month_closings')->where('unit', $unit)->orderByDesc('month')->limit(12)->get(),
        ]);
    }
}

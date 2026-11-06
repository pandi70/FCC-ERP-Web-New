<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Stores\Services\MonthEndService;

/** Monthly Value Closing (desktop Monthlyvalueclosing): the weighted average cost of the last closed month. */
class ValueClosing extends Component
{
    public string $notice = '';

    /** @var array<int|string, string> */
    public array $values = [];

    public function mount(): void
    {
        Gate::authorize('stores.close');
    }

    public function saveValue(int $id, MonthEndService $monthEnd): void
    {
        Gate::authorize('stores.close');
        $this->resetErrorBag();
        $monthEnd->setValue(app(UnitContext::class)->id(), $id, (float) ($this->values[$id] ?? 0));
        unset($this->values[$id]);
    }

    public function close(MonthEndService $monthEnd): void
    {
        Gate::authorize('stores.close');
        $this->resetErrorBag();
        $done = $monthEnd->closeValue(app(UnitContext::class)->id(), auth()->user()->empcode ?: auth()->user()->username);
        $this->notice = Carbon::parse($done->month)->format('M Y').' value closed.';
    }

    public function render(MonthEndService $monthEnd): View
    {
        $unit = app(UnitContext::class)->id();
        $closed = $monthEnd->lastClosed($unit);
        $month = $closed ? Carbon::parse($closed->month) : null;

        return view('stores::livewire.value-closing', [
            'closed' => $closed, 'month' => $month,
            'unvalued' => $closed ? $monthEnd->unvalued($unit, $closed->month) : collect(),
            'billPending' => $closed ? DB::table('str_grns')->where('unit', $unit)->whereBetween('qa_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->whereNull('bill_pass_date')->whereNotIn('po_type', [9, 10])->count() : 0,
            'unpriced' => $closed && $closed->value_closed_at ? DB::table('str_month_stock')->where('unit', $unit)->where('month', $closed->month)->where('closing', '>', 0)->where('unit_value', '<=', 0)->count() : 0,
            'types' => config('fcc_stores.movement_types'),
        ]);
    }
}

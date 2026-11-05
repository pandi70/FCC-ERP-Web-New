<?php

namespace Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\UnitContext;
use Illuminate\View\View;
use Modules\Planning\Services\ScheduleSheetService;
use Modules\Sales\Models\WorkOrder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Page wrappers: layout + one Livewire component. Permissions are checked in the routes and the components. */
class PlanningPageController extends Controller
{
    public function schedules(): View
    {
        return view('planning::pages.schedules');
    }

    public function schedule(WorkOrder $workOrder): View
    {
        $this->sameUnit($workOrder->unit);

        return view('planning::pages.schedule', ['workOrder' => $workOrder]);
    }

    /** Manufacturing Schedule sheet with the order's serial numbers. */
    public function template(WorkOrder $workOrder, ScheduleSheetService $sheets): StreamedResponse
    {
        $this->sameUnit($workOrder->unit);

        return $sheets->templateResponse($workOrder);
    }

    private function sameUnit(int $unit): void
    {
        abort_unless($unit === app(UnitContext::class)->id(), 404);
    }
}

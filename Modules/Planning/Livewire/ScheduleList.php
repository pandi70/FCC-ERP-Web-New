<?php

namespace Modules\Planning\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Planning\Models\ManufacturingSchedule;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\WorkOrder;

/**
 * WOListForm (CR Rev 4.4, 4.1): New lists the work orders whose contract review is
 * released and not yet planned; the other filters list schedules by status.
 */
class ScheduleList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $mode = 'new';

    public function mount(): void
    {
        Gate::authorize('planning.schedule.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'mode'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $schedules = ManufacturingSchedule::query()->whereColumn('work_order_id', 'work_orders.id');
        $orders = WorkOrder::query()
            ->inCurrentUnit()
            ->where('status', '!=', 'cancelled')
            ->with(['customer:id,code,company_name', 'contractReview:id,work_order_id,stage,issue_no,approved_at', 'lines:id,work_order_id'])
            ->addSelect(['schedule_status' => (clone $schedules)->select('status'), 'schedule_issue' => (clone $schedules)->select('issue_no')])
            ->search($this->search)
            ->when($this->mode === 'new', fn ($q) => $q->whereHas('contractReview', fn ($c) => $c->where('stage', ContractReview::APPROVED))
                ->whereNotExists((clone $schedules)->select('id')))
            ->when(in_array($this->mode, [ManufacturingSchedule::DRAFT, ManufacturingSchedule::SAVED, ManufacturingSchedule::RELEASED], true),
                fn ($q) => $q->whereExists((clone $schedules)->select('id')->where('status', $this->mode)))
            ->when($this->mode === 'all', fn ($q) => $q->where(fn ($q) => $q->whereExists((clone $schedules)->select('id'))
                ->orWhereHas('contractReview', fn ($c) => $c->where('stage', ContractReview::APPROVED))))
            ->orderByDesc('id')
            ->paginate(25);

        return view('planning::livewire.schedule-list', ['orders' => $orders]);
    }
}

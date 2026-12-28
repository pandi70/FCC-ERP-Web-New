<?php

namespace Modules\Release\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Release\Services\ReleaseReportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Product Release reports: MS-6C (detailed, consolidated), shipment schedule, OTD. */
class ReleaseReports extends Component
{
    public string $report = 'ms6c';

    public string $from = '';

    public string $to = '';

    public string $serial = '';

    public bool $shown = false;

    public function mount(): void
    {
        Gate::authorize('release.view');
        $this->from = now()->startOfMonth()->toDateString();
        $this->to = now()->toDateString();
    }

    public function updatedReport(): void
    {
        $this->shown = false;
    }

    private function filters(): array
    {
        abort_unless(array_key_exists($this->report, ReleaseReportService::REPORTS), 404);
        if (ReleaseReportService::REPORTS[$this->report][1]) {
            $this->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from'], ['to.after_or_equal' => 'To date is earlier than from date.']);
        }

        return ['from' => $this->from, 'to' => $this->to, 'serial' => trim($this->serial)];
    }

    public function show(ReleaseReportService $reports): void
    {
        $reports->run($this->report, app(UnitContext::class)->id(), $this->filters()); // validates the period (OTD) before showing
        $this->shown = true;
    }

    public function export(ReleaseReportService $reports): StreamedResponse
    {
        Gate::authorize('release.view');
        $rows = $reports->run($this->report, app(UnitContext::class)->id(), $this->filters());

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            if ($rows->isNotEmpty()) {
                fputcsv($out, array_keys($rows->first()), ',', '"', '');
            }
            foreach ($rows as $r) {
                fputcsv($out, array_values($r), ',', '"', '');
            }
            fclose($out);
        }, str_replace([' ', '(', ')'], ['-', '', ''], ReleaseReportService::REPORTS[$this->report][0]).'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(ReleaseReportService $reports): View
    {
        $rows = $this->shown ? $reports->run($this->report, app(UnitContext::class)->id(), ['from' => $this->from, 'to' => $this->to, 'serial' => trim($this->serial)]) : collect();

        return view('release::livewire.reports', ['reports' => ReleaseReportService::REPORTS, 'rows' => $rows->take(500), 'total' => $rows->count()]);
    }
}

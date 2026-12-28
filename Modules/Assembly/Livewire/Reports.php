<?php

namespace Modules\Assembly\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Assembly\Services\ReportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Assembly reports: Assembly WIP, Actuator list, Spare part numbers, Sub assembly serial numbers. */
class Reports extends Component
{
    public string $report = 'wip';

    public string $from = '';

    public string $to = '';

    /** @var array<string, string> spare part filters */
    public array $filter = ['customer' => '', 'wo' => '', 'serial' => '', 'part' => ''];

    /** report option: orders pending|completed, return_reasons all|received|pending, return_lines raised|stores */
    public string $option = '';

    public bool $shown = false;

    public function mount(): void
    {
        Gate::authorize('assembly.view');
        $this->from = now()->startOfMonth()->toDateString();
        $this->to = now()->toDateString();
    }

    public function updatedReport(): void
    {
        $this->shown = false;
        $this->option = (string) array_key_first(self::options()[$this->report] ?? ['' => '']);
    }

    public function show(): void
    {
        $this->validateDates();
        $this->shown = true;
    }

    public function export(ReportService $reports): StreamedResponse
    {
        Gate::authorize('assembly.view');
        $this->validateDates();
        $rows = $reports->run($this->report, app(UnitContext::class)->id(), $this->filter + ['from' => $this->from, 'to' => $this->to, 'option' => $this->option]);
        $title = ReportService::reports()[$this->report] ?? 'Assembly report';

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
        }, str_replace(' ', '-', $title).'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, array<string, string>> */
    public static function options(): array
    {
        return ['orders' => ['pending' => 'Pending (order date)', 'completed' => 'Completed (completed date)'],
            'return_reasons' => ['all' => 'All', 'received' => 'Stores received', 'pending' => 'Stores not received'],
            'return_lines' => ['raised' => 'Assembly raised date', 'stores' => 'Stores decision date']];
    }

    private function validateDates(): void
    {
        abort_unless(array_key_exists($this->report, ReportService::reports()), 404);
        $this->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from'], ['to.after_or_equal' => 'To date is earlier than from date.']);
    }

    public function render(ReportService $reports): View
    {
        $rows = $this->shown ? $reports->run($this->report, app(UnitContext::class)->id(), $this->filter + ['from' => $this->from, 'to' => $this->to, 'option' => $this->option]) : collect();

        return view('assembly::livewire.reports', ['reports' => ReportService::reports(), 'rows' => $rows->take(500), 'total' => $rows->count(),
            'dated' => in_array($this->report, ['wip', 'subassembly', 'orders', 'return_reasons', 'return_lines'], true), 'options' => self::options()[$this->report] ?? []]);
    }
}

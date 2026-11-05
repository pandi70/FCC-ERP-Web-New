<?php

namespace Modules\Purchase\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\PurchaseReportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Purchase reports with filters, totals and Excel (CSV) download. */
class PurchaseReports extends Component
{
    private const SHOW = 500;

    #[Url]
    public string $report = 'pending';

    /** @var array<string, string> */
    #[Url]
    public array $f = ['from' => '', 'to' => '', 'supplier_id' => '', 'po_type' => '', 'group' => '', 'part' => '', 'po' => '', 'originator' => '', 'flag' => '', 'critical' => '', 'method' => ''];

    public function mount(): void
    {
        Gate::authorize('purchase.orders.view');
        if (! isset(PurchaseReportService::REPORTS[$this->report])) {
            $this->report = 'pending';
        }
        if (($this->f['from'] ?? '') === '' && in_array('dates', PurchaseReportService::REPORTS[$this->report][2], true)) {
            $this->f['from'] = now()->month <= 3 ? now()->subYear()->format('Y').'-04-01' : now()->format('Y').'-04-01'; // financial year
        }
    }

    /** A new report keeps only the filters it uses, so nothing hidden narrows it. */
    public function updatedReport(): void
    {
        if (! isset(PurchaseReportService::REPORTS[$this->report])) {
            $this->report = 'pending';
        }
        $uses = PurchaseReportService::REPORTS[$this->report][2];
        $groups = ['from' => 'dates', 'to' => 'dates', 'supplier_id' => 'supplier', 'po_type' => 'type', 'group' => 'group', 'part' => 'part',
            'po' => 'po', 'originator' => 'originator', 'flag' => 'flags', 'critical' => 'critical', 'method' => 'method'];
        foreach ($groups as $key => $group) {
            if (! in_array($group, $uses, true)) {
                $this->f[$key] = '';
            }
        }
    }

    public function clear(): void
    {
        $this->f = array_map(fn () => '', $this->f);
    }

    /** Desktop "Export to Excel": the whole report as a CSV that Excel opens. */
    public function export(PurchaseReportService $reports): StreamedResponse
    {
        Gate::authorize('purchase.orders.view');
        $result = $reports->run($this->report, $this->f);
        $name = str_replace(' ', '-', PurchaseReportService::REPORTS[$this->report][0]).'-'.now()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_values($result['columns']), ',', '"', '');
            foreach ($result['rows'] as $row) {
                fputcsv($out, array_map(fn ($k) => $row[$k] ?? '', array_keys($result['columns'])), ',', '"', '');
            }
            if ($result['totals'] !== []) {
                fputcsv($out, array_map(fn ($k) => $result['totals'][$k] ?? '', array_keys($result['columns'])), ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(PurchaseReportService $reports): View
    {
        $def = PurchaseReportService::REPORTS[$this->report];
        $result = $reports->run($this->report, $this->f);

        return view('purchase::livewire.purchase-reports', [
            'def' => $def, 'result' => $result, 'shown' => $result['rows']->take(self::SHOW), 'limit' => self::SHOW,
            'groups' => collect(PurchaseReportService::REPORTS)->groupBy(fn ($r) => $r[1], true),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all(),
            'partGroups' => DB::table('pur_part_groups')->get(['code', 'description'])->sortBy('code', SORT_NATURAL)->pluck('description', 'code')->all(),
            'methods' => DB::table('pur_assessment_methods')->orderBy('code')->pluck('description', 'code')->all(),
            'originators' => DB::table('pur_orders')->whereNotNull('created_by_code')->distinct()->orderBy('created_by_code')->pluck('created_by_code')->all(),
        ]);
    }
}

<?php

namespace Modules\Stores\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Purchase\Models\Supplier;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A report list with filters, totals and Excel (CSV) download. The Stores and Quality reports share it. */
abstract class ReportScreen extends Component
{
    private const SHOW = 500;

    #[Url]
    public string $report = '';

    /** @var array<string, string> */
    #[Url]
    public array $f = ['from' => '', 'to' => '', 'supplier_id' => '', 'group' => '', 'part' => '', 'month' => '', 'months' => '', 'dc_type' => '', 'state' => '', 'positive' => '', 'wo' => '', 'serial' => ''];

    /** The report service: reports(), months(), run(). */
    abstract protected function service(): object;

    abstract protected function permission(): string;

    /** What an empty month filter means. */
    protected function monthBlank(): string
    {
        return 'Open month';
    }

    public function mount(): void
    {
        Gate::authorize($this->permission());
        $this->settle();
    }

    public function updatedReport(): void
    {
        $this->settle();
    }

    /** A report keeps only the filters it uses, so nothing hidden narrows it. */
    private function settle(): void
    {
        $reports = $this->service()->reports();
        if (! isset($reports[$this->report])) {
            $this->report = array_key_first($reports);
        }
        $uses = $reports[$this->report][2];
        foreach (array_keys($this->f) as $key) {
            $used = in_array($key === 'supplier_id' ? 'supplier' : $key, $uses, true);
            if (! $used) {
                $this->f[$key] = '';
            }
        }
        if (in_array('from', $uses, true) && $this->f['from'] === '') {
            $this->f['from'] = now()->month <= 3 ? now()->subYear()->format('Y').'-04-01' : now()->format('Y').'-04-01'; // financial year
        }
        if (in_array('positive', $uses, true) && $this->f['positive'] === '') {
            $this->f['positive'] = '1';
        }
    }

    public function clear(): void
    {
        $this->f = array_map(fn () => '', $this->f);
    }

    /** Desktop "Export to Excel": the whole report as a CSV that Excel opens. */
    public function export(): StreamedResponse
    {
        Gate::authorize($this->permission());
        $result = $this->service()->run($this->report, $this->f);
        $name = str_replace([' ', '/'], '-', $this->service()->reports()[$this->report][0]).'-'.now()->format('Ymd').'.csv';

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

    public function render(): View
    {
        $reports = $this->service()->reports();
        $result = $this->service()->run($this->report, $this->f);

        return view('stores::livewire.report-screen', [
            'def' => $reports[$this->report], 'result' => $result, 'shown' => $result['rows']->take(self::SHOW), 'limit' => self::SHOW,
            'groups' => collect($reports)->groupBy(fn ($r) => $r[1], true), 'months' => $this->service()->months(), 'monthBlank' => $this->monthBlank(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'code', 'name'])->mapWithKeys(fn ($s) => [$s->id => "{$s->code} - {$s->name}"])->all(),
            'partGroups' => DB::table('pur_part_groups')->get(['code', 'description'])->sortBy('code', SORT_NATURAL)->pluck('description', 'code')->all(),
        ]);
    }
}

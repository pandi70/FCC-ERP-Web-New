<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Json;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Bom\Services\AssemblyBomService;

/** One Assembly BOM: its lines and the step it is at. */
class AssemblyBomForm extends Component
{
    #[Locked]
    public string $bomNo;

    /** @var array<string, string> */
    public array $line = ['part_number' => '', 'qty' => '1', 'section' => ''];

    public string $reason = '';

    public string $assemblyDate = '';

    public string $exWorksDate = '';

    public string $notice = '';

    public string $amendType = '';

    public string $amendCategory = '';

    public string $remarks = '';

    /** @var array<string, bool> */
    public array $progress = [];

    public function mount(string $bomNo, AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.view');
        $this->bomNo = $service->find($bomNo)->bom_no;
        [$ms4b, $ms6b] = $service->scheduleDates((string) $service->find($bomNo)->serial_no);
        $this->assemblyDate = (string) $ms4b;
        $this->exWorksDate = (string) $ms6b;
        $this->loadEditable($service);
    }

    private function loadEditable(AssemblyBomService $service): void
    {
        $bom = $service->find($this->bomNo);
        $this->remarks = (string) $bom->remarks;
        $this->progress = collect(AssemblyBomService::PROGRESS)->keys()->mapWithKeys(fn ($k) => [$k => (bool) ($bom->{$k} ?? false)])->all();
    }

    /** Type-ahead for the part number box. @return list<array{value: string, label: string, meta: string}> */
    #[Json]
    public function searchParts(string $term, string $by = 'number'): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }
        $column = $by === 'description' ? 'description' : 'part_number';
        $query = DB::table('bom_part_numbers');
        foreach (preg_split('/\s+/', $term) as $word) {
            $query->where($column, 'like', "%{$word}%");
        }

        return $query->orderBy('part_number')->limit(25)->get(['part_number', 'description', 'uom'])
            ->map(fn ($p) => ['value' => $p->part_number, 'label' => (string) $p->description, 'meta' => (string) $p->uom])->all();
    }

    public function addLine(AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.create');
        $this->resetErrorBag();
        $service->addLine($this->bomNo, $this->line['part_number'], (float) $this->line['qty'], $this->line['section']);
        $this->line = ['part_number' => '', 'qty' => '1', 'section' => $this->line['section']];
    }

    public function removeLine(int $id, AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.create');
        $service->removeLine($this->bomNo, $id);
    }

    public function issue(AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.create');
        $this->resetErrorBag();
        $service->issueForChecking($this->bomNo, auth()->user());
        $this->notice = 'Issued for checking.';
    }

    public function returnBom(AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.check');
        $this->resetErrorBag();
        $service->returnForCorrection($this->bomNo, $this->reason, auth()->user());
        $this->reason = '';
        $this->notice = 'Returned for correction.';
    }

    public function release(AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.check');
        $this->resetErrorBag();
        $service->release($this->bomNo, auth()->user());
        $this->notice = 'BOM released for manufacturing. Planning can now release it for indent.';
    }

    public function releaseForIndent(AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.plan');
        $this->resetErrorBag();
        $this->validate(['assemblyDate' => ['required', 'date'], 'exWorksDate' => ['required', 'date']], [], ['assemblyDate' => 'MS-4B date', 'exWorksDate' => 'MS-6B date']);
        $service->releaseForIndent($this->bomNo, $this->assemblyDate, $this->exWorksDate, auth()->user());
        $this->notice = 'Released for indent: the next MRP run plans this serial.';
    }

    public function amend(AssemblyBomService $service)
    {
        Gate::authorize('bom.assembly.create');
        $this->resetErrorBag();
        $bom = $service->amend($this->bomNo, auth()->user(), $this->amendType, $this->amendCategory ?: null);
        if ($bom->bom_no === $this->bomNo) {
            $this->loadEditable($service);
            $this->notice = 'Hold ended: the BOM is open for editing again.';

            return null;
        }

        return $this->redirectRoute('bom.assembly.show', $bom->bom_no);
    }

    public function hold(AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.create');
        $this->resetErrorBag();
        $service->hold($this->bomNo, auth()->user());
        $this->notice = 'Serial held for the manufacturing process. No Assembly Order can be raised until the BOM is amended under Type B.';
    }

    public function saveProgress(AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.create');
        $service->setProgress($this->bomNo, $this->progress);
        $this->notice = 'BOM progress saved.';
    }

    public function saveRemarks(AssemblyBomService $service): void
    {
        Gate::authorize('bom.assembly.create');
        $this->resetErrorBag();
        $service->setRemarks($this->bomNo, $this->remarks);
        $this->notice = 'Remarks updated.';
    }

    public function render(AssemblyBomService $service): View
    {
        return view('bom::livewire.assembly-form', [
            'b' => $service->find($this->bomNo), 'stages' => AssemblyBomService::STAGES, 'sections' => AssemblyBomService::SECTIONS,
            'amendTypes' => AssemblyBomService::AMEND_TYPES, 'progressLabels' => AssemblyBomService::PROGRESS, 'history' => $service->history($this->bomNo),
            'categories' => DB::table('bom_amendment_categories')->orderBy('description')->pluck('description', 'code')->all(),
            'lines' => DB::table('bom_assembly_lines as l')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'l.part_number')->where('l.bom_no', $this->bomNo)->orderBy('l.sno')->get(['l.*', 'p.description', 'p.uom', 'p.approval_status']),
            'clusters' => DB::table('bom_assembly_cluster_lines')->where('bom_no', $this->bomNo)->get()->groupBy('cluster_no'),
        ]);
    }
}

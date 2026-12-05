<?php

namespace Modules\Bom\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Bom\Services\DarService;

/** Deviation Authorization Requests (VB6 DeviationAuthorizationRequest and DARApprovalList). */
class Dars extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $pendingOnly = false;

    /** @var array<string, string> */
    public array $dar = ['po_no' => '', 'part_number' => '', 'trace_no' => '', 'qty' => '', 'ncr_no' => '', 'grn_ref' => '', 'deviation' => ''];

    public ?int $deciding = null;

    public string $decision = '';

    public string $remarks = '';

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('bom.eco.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'pendingOnly'], true)) {
            $this->resetPage();
        }
    }

    public function raise(DarService $dars): void
    {
        Gate::authorize('bom.dar.raise');
        $this->resetErrorBag();
        $no = $dars->raise(app(UnitContext::class)->id(), $this->dar, auth()->user());
        $this->reset('dar');
        $this->notice = "{$no} raised.";
    }

    public function choose(int $id): void
    {
        Gate::authorize('bom.dar.approve');
        $this->deciding = $id;
        $this->reset('decision', 'remarks');
    }

    public function decide(DarService $dars): void
    {
        Gate::authorize('bom.dar.approve');
        $this->resetErrorBag();
        $row = DB::table('bom_dars')->find((int) $this->deciding) ?? abort(404);
        $level = $row->approved1_on === null ? 1 : 2;
        $dars->decide($row->id, $level, $this->decision === '' ? null : $this->decision === '1', $this->remarks, auth()->user());
        $this->reset('deciding', 'decision', 'remarks');
        $this->notice = "{$row->dar_no}: approval {$level} saved.";
    }

    public function render(): View
    {
        $term = trim($this->search);

        return view('bom::livewire.dars', [
            'rows' => DB::table('bom_dars as d')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'd.part_number')->where('d.unit', app(UnitContext::class)->id())
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('d.dar_no', 'like', "%{$term}%")->orWhere('d.po_no', 'like', "%{$term}%")->orWhere('d.part_number', 'like', "%{$term}%")->orWhere('d.grn_ref', 'like', "%{$term}%")))
                ->when($this->pendingOnly, fn ($q) => $q->where(fn ($w) => $w->whereNull('d.approved1_on')->orWhereNull('d.approved2_on')))
                ->orderByDesc('d.dar_date')->orderByDesc('d.dar_no')->select('d.*', 'p.description')->paginate(25),
        ]);
    }
}

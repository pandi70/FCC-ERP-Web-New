<?php

namespace Modules\Bom\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Bom\Services\AssemblyBomService;

/** Assembly BOMs, and starting a new one for a serial (desktop BOM list). */
class AssemblyBomList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $stage = '';

    public string $serial = '';

    public string $copyFrom = '';

    public string $spareSerial = '';

    public function mount(): void
    {
        Gate::authorize('bom.assembly.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'stage'], true)) {
            $this->resetPage();
        }
    }

    public function create(AssemblyBomService $service)
    {
        Gate::authorize('bom.assembly.create');
        $this->validate(['serial' => ['required', 'string']], ['serial.required' => 'Kindly select the serial number.']);
        $bom = $service->create(app(UnitContext::class)->id(), $this->serial, auth()->user(), trim($this->copyFrom));

        return $this->redirectRoute('bom.assembly.show', $bom->bom_no);
    }

    /** Desktop BOM - Spare: the spare part's own BOM, released at once. */
    public function createSpare(AssemblyBomService $service)
    {
        Gate::authorize('bom.assembly.create');
        $this->validate(['spareSerial' => ['required', 'string']], ['spareSerial.required' => 'Kindly select the spare serial number.']);
        $bom = $service->createSpare(app(UnitContext::class)->id(), $this->spareSerial, auth()->user());

        return $this->redirectRoute('bom.assembly.show', $bom->bom_no);
    }

    public function render(AssemblyBomService $service): View
    {
        $term = trim($this->search);
        $rows = DB::table('bom_assemblies as b')->leftJoin('mrp_serials as s', 's.serial_no', '=', 'b.serial_no')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('b.bom_no', 'like', "%{$term}%")->orWhere('b.serial_no', 'like', "%{$term}%")->orWhere('b.wo_no', 'like', "%{$term}%")->orWhere('b.tag_no', 'like', "%{$term}%")))
            ->when($this->stage !== '', fn ($q) => $q->where('b.stage', $this->stage))
            ->orderByDesc('b.id')->selectRaw('b.*, s.assembly_date, s.status as serial_status, (SELECT COUNT(*) FROM bom_assembly_lines l WHERE l.bom_no = b.bom_no) as line_count')->paginate(25);

        return view('bom::livewire.assembly-list', ['rows' => $rows, 'stages' => AssemblyBomService::STAGES, 'serials' => $service->serialsWithoutBom(app(UnitContext::class)->id()), 'spares' => $service->spareSerials(app(UnitContext::class)->id())]);
    }
}

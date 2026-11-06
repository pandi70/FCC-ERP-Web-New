<?php

namespace Modules\Ppc\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Modules\Ppc\Services\PpcService;

/** Paint Index (desktop Paintindex): the coating system of each serial, typed in or uploaded from Excel. */
class PaintIndex extends Component
{
    use WithFileUploads, WithPagination;

    public string $wo = '';

    public string $serial = '';

    public string $type = '';

    public string $coating = '';

    public bool $replace = false;

    public string $search = '';

    public string $notice = '';

    /** @var mixed */
    public $sheet = null;

    public function mount(): void
    {
        Gate::authorize('ppc.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    private function by(): string
    {
        return auth()->user()->empcode ?: auth()->user()->username;
    }

    public function save(PpcService $ppc): void
    {
        Gate::authorize('ppc.paint');
        $this->validate(['wo' => 'required', 'serial' => 'required', 'type' => 'required', 'coating' => 'required'], ['wo.required' => 'Invalid WO number.', 'serial.required' => 'Invalid serial number.', 'type.required' => 'Kindly select the AO type.', 'coating.required' => 'Invalid coating number.']);
        $ppc->saveIndex(trim($this->wo), trim($this->serial), $this->type, trim($this->coating), $this->by(), $this->replace);
        $this->reset('wo', 'serial', 'type', 'coating', 'replace');
        $this->notice = 'Data updated.';
    }

    public function edit(int $id): void
    {
        Gate::authorize('ppc.paint');
        $row = DB::table('ppc_paint_index')->find($id);
        $this->wo = $row->wo_no;
        $this->serial = $row->serial_no;
        $this->type = $row->ao_type;
        $this->coating = $row->coating_code;
        $this->replace = true;
    }

    public function upload(PpcService $ppc): void
    {
        Gate::authorize('ppc.paint');
        $this->validate(['sheet' => 'required|file|mimes:xlsx,xls,csv'], ['sheet.required' => 'Choose the Excel file.']);
        $count = $ppc->uploadIndex($ppc->sheetRows($this->sheet->getRealPath(), 4), $this->by());
        $this->reset('sheet');
        $this->notice = "{$count} rows uploaded.";
    }

    public function render(): View
    {
        $term = trim($this->search);

        return view('ppc::livewire.paint-index', [
            'types' => DB::table('ppc_ao_types')->orderBy('code')->pluck('description', 'code')->map(fn ($t) => trim($t))->all(),
            'coatings' => DB::table('ppc_coating_systems')->select('code')->distinct()->orderBy('code')->pluck('code')->all(),
            'rows' => DB::table('ppc_paint_index')->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('wo_no', 'like', "%{$term}%")->orWhere('serial_no', 'like', "%{$term}%")))->orderBy('wo_no')->orderBy('serial_no')->paginate(25),
        ]);
    }
}

<?php

namespace Modules\Release\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\Ppc\Services\PpcService;
use Modules\Release\Services\ReleaseService;

/** Rescheduling MS-6C (desktop ReschedulingMS6C): a new MS-6C date per finished valve, typed in or uploaded from Excel / CSV. */
class Ms6cRescheduling extends Component
{
    use WithFileUploads;

    public string $mode = 'new';

    public string $fWo = '';

    public string $fSerial = '';

    public string $wo = '';

    public string $serial = '';

    public string $date = '';

    public string $notice = '';

    /** @var mixed */
    public $sheet = null;

    public function mount(): void
    {
        Gate::authorize('release.view');
        if (! Gate::allows('release.ms6c')) {
            $this->mode = 'view';
        }
    }

    public function updatedMode(): void
    {
        $this->reset('wo', 'serial', 'date', 'notice');
    }

    private function by(): string
    {
        return auth()->user()->empcode ?: auth()->user()->username;
    }

    public function pick(string $wo, string $serial, ?string $date): void
    {
        $this->wo = $wo;
        $this->serial = $serial;
        $this->date = (string) $date;
    }

    public function save(ReleaseService $release): void
    {
        Gate::authorize('release.ms6c');
        $this->resetErrorBag();
        if ($this->wo === '' || $this->serial === '') {
            $this->addError('serial', 'Kindly select the WO number.');

            return;
        }
        $release->rescheduleMs6c(app(UnitContext::class)->id(), $this->wo, $this->serial, $this->date, $this->by());
        $this->notice = "MS-6C of {$this->serial} saved.";
        $this->reset('wo', 'serial', 'date');
    }

    public function upload(ReleaseService $release, PpcService $ppc): void
    {
        Gate::authorize('release.ms6c');
        $this->validate(['sheet' => 'required|file|mimes:xlsx,xls,csv,txt'], ['sheet.required' => 'Choose the Excel or CSV file.']);
        $count = $release->uploadMs6c(app(UnitContext::class)->id(), $ppc->sheetRows($this->sheet->getRealPath(), 3), $this->by());
        $this->reset('sheet');
        $this->notice = "{$count} rows uploaded.";
    }

    public function render(ReleaseService $release): View
    {
        return view('release::livewire.ms6c', ['rows' => $release->ms6cSerials(app(UnitContext::class)->id(), $this->mode === 'new' ? 'new' : 'modify', trim($this->fWo), trim($this->fSerial))]);
    }
}

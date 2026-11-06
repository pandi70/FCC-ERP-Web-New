<?php

namespace Modules\Bom\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/** Spec amendments waiting for a new BOM. While one is open the serial cannot get an assembly order. */
class SpecAmendments extends Component
{
    use WithPagination;

    /** @var array<string, string> */
    public array $form = ['amendment_no' => '', 'serial_no' => '', 'remarks' => ''];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('bom.assembly.view');
    }

    public function save(): void
    {
        Gate::authorize('bom.spec.manage');
        $this->validate(['form.amendment_no' => ['required', 'string', 'max:30'], 'form.serial_no' => ['required', 'string', 'max:40'], 'form.remarks' => ['nullable', 'string', 'max:300']], [], ['form.amendment_no' => 'amendment number', 'form.serial_no' => 'serial number']);
        $unit = app(UnitContext::class)->id();
        $serial = DB::table('mrp_serials')->where('unit', $unit)->where('serial_no', trim($this->form['serial_no']))->first();
        if ($serial === null) {
            $this->addError('form.serial_no', 'Invalid serial number.');

            return;
        }
        DB::table('bom_spec_amendments')->insert(['unit' => $unit, 'amendment_no' => trim($this->form['amendment_no']), 'amendment_date' => now()->toDateString(), 'wo_no' => $serial->wo_no, 'serial_no' => $serial->serial_no, 'remarks' => trim($this->form['remarks']) ?: null,
            'raised_by_code' => auth()->user()->empcode ?: auth()->user()->username, 'created_at' => now(), 'updated_at' => now()]);
        $this->form = ['amendment_no' => '', 'serial_no' => '', 'remarks' => ''];
        $this->notice = 'Spec amendment recorded. The serial waits for its new BOM.';
    }

    public function cancel(int $id): void
    {
        Gate::authorize('bom.spec.manage');
        abort_unless(DB::table('bom_spec_amendments')->where('id', $id)->where('unit', app(UnitContext::class)->id())->exists(), 404);
        DB::table('bom_spec_amendments')->where('id', $id)->update(['cancelled' => true, 'updated_at' => now()]);
        $this->notice = 'Spec amendment cancelled.';
    }

    public function render(): View
    {
        return view('bom::livewire.spec-amendments', ['rows' => DB::table('bom_spec_amendments')->where('unit', app(UnitContext::class)->id())->orderByRaw('bom_no IS NOT NULL OR cancelled')->orderByDesc('id')->paginate(25)]);
    }
}

<?php

namespace Modules\Assembly\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Assembly\Services\CertificateService;

/** Valve test certificate (C# Production "Valve Test Certificate"): make the certificate, enter the additional checks, print. */
class TestCertificate extends Component
{
    public string $search = '';

    public string $wo = '';

    public string $serial = '';

    /** @var array<string, array{ref_doc: string, result: string}> */
    public array $checks = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('assembly.view');
    }

    public function openWo(string $wo): void
    {
        $this->resetErrorBag();
        $this->reset('serial', 'checks');
        $wo = trim($wo);
        if (! DB::table('mrp_serials')->where('unit', app(UnitContext::class)->id())->where('wo_no', $wo)->exists()) {
            $this->addError('wo', 'Invalid work order number.');

            return;
        }
        $this->wo = $wo;
    }

    public function make(string $serial, CertificateService $vtc): void
    {
        Gate::authorize('assembly.vtc');
        $this->resetErrorBag();
        $row = $vtc->create(app(UnitContext::class)->id(), $serial, auth()->user());
        $this->notice = "Valve test certificate reference number {$row->vtc_no} created.";
        $this->pick($serial, $vtc);
    }

    public function pick(string $serial, CertificateService $vtc): void
    {
        $this->resetErrorBag();
        $row = DB::table('asm_test_certificates')->where('unit', app(UnitContext::class)->id())->where('serial_no', $serial)->first();
        if ($row === null) {
            $this->addError('serial', 'Make the valve test certificate first.');

            return;
        }
        $this->wo = $row->wo_no;
        $this->serial = $serial;
        $this->checks = $vtc->checks($row);
    }

    public function save(CertificateService $vtc): void
    {
        Gate::authorize('assembly.vtc');
        $vtc->saveChecks(app(UnitContext::class)->id(), $this->serial, $this->checks, auth()->user());
        $this->notice = "Additional checks saved for {$this->serial}.";
    }

    public function render(CertificateService $vtc): View
    {
        $unit = app(UnitContext::class)->id();

        return view('assembly::livewire.test-certificate', [
            'list' => $this->wo === '' ? $vtc->list($unit, trim($this->search)) : collect(),
            'serials' => $this->wo !== '' ? $vtc->serials($unit, $this->wo) : collect(),
            'current' => $this->serial !== '' ? DB::table('asm_test_certificates')->where('serial_no', $this->serial)->first() : null,
            'checkNames' => config('fcc_assembly.vtc_checks'),
        ]);
    }
}

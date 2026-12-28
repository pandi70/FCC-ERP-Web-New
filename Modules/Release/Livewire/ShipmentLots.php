<?php

namespace Modules\Release\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Release\Services\ReleaseService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shipment Lot (desktop ShipmentLot): New gives one lot number to the chosen serials of a WO, Modify changes it, View lists all with the MS dates. */
class ShipmentLots extends Component
{
    public string $mode = 'new';

    public string $wo = '';

    public string $serial = '';

    /** @var list<string> */
    public array $selected = [];

    public string $lot = '';

    public bool $withLot = false;

    public bool $shown = false;

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('release.view');
        if (! Gate::allows('release.shipment-lot')) {
            $this->mode = 'view';
        }
    }

    public function updatedMode(): void
    {
        $this->reset('wo', 'serial', 'selected', 'lot', 'shown', 'notice');
    }

    public function search(): void
    {
        $this->resetErrorBag();
        if ($this->mode !== 'view' && trim($this->wo) === '') {
            $this->addError('wo', 'Kindly enter the work order number.');

            return;
        }
        $this->selected = [];
        $this->shown = true;
    }

    public function save(ReleaseService $release): void
    {
        Gate::authorize('release.shipment-lot');
        $this->resetErrorBag();
        $count = $release->saveLot(app(UnitContext::class)->id(), trim($this->wo), array_values($this->selected), trim($this->lot), auth()->user()->empcode ?: auth()->user()->username, $this->mode === 'new');
        $this->notice = "Lot {$this->lot} saved for {$count} serial(s).";
        $this->reset('selected', 'lot');
    }

    private function rows(ReleaseService $release)
    {
        if (! $this->shown) {
            return collect();
        }
        $mode = $this->mode === 'view' && $this->withLot ? 'lot' : $this->mode;

        return $release->lotSerials(app(UnitContext::class)->id(), $mode, trim($this->wo), trim($this->serial));
    }

    public function export(ReleaseService $release): StreamedResponse
    {
        Gate::authorize('release.view');
        $rows = $this->rows($release);
        $date = fn ($d) => $d ? Carbon::parse($d)->format('d-m-Y') : '';

        return response()->streamDownload(function () use ($rows, $date) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Customer', 'Work order number', 'Serial number', 'Description', 'Partial shipment', 'Final destination', 'Site location', 'Ship to', 'SCOMET', 'MS-4C/4B', 'MS-5C',
                'Planned lot', 'Shipment lot', 'MS-6B', 'MS-6C', 'BOA-6C', 'Expected shipment', 'Last updated by', 'Last updated on'], ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, [$r->customer, $r->wo_no, $r->serial_no, $r->description, $r->cr->partial ?? '', $r->cr->destination ?? '', $r->cr->site ?? '', $r->ship_to_code ?: 'A', $r->cr ? ($r->cr->scomet ? 'Yes' : 'No') : '',
                    $date($r->ms4), $date($r->ms5), $r->planned_lot, $r->lot_no, $date($r->ms6b), $date($r->ms6c), $r->boa6c, $date($r->expected), $r->lot_updated_by, $date($r->lot_updated_at)], ',', '"', '');
            }
            fclose($out);
        }, 'Shipment lots '.now()->format('d-m-Y').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(ReleaseService $release): View
    {
        $unit = app(UnitContext::class)->id();

        return view('release::livewire.shipment-lots', ['rows' => $this->rows($release), 'orders' => $this->mode === 'view' ? [] : $release->lotOrders($unit, $this->mode)]);
    }
}

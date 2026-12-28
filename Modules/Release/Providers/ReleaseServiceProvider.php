<?php

namespace Modules\Release\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Release\Console\ImportOldRelease;
use Modules\Release\Livewire\Ms6cRescheduling;
use Modules\Release\Livewire\ReleaseReports;
use Modules\Release\Livewire\ShipDays;
use Modules\Release\Livewire\ShipmentLots;

/** Product Release (desktop "10.Product Release"): shipment lots, MS-6C rescheduling, reports. Plan: docs/PLAN-Assembly-Release.md step 3 */
class ReleaseServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'release';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function boot(): void
    {
        parent::boot();

        Livewire::component('release.shipment-lots', ShipmentLots::class);
        Livewire::component('release.ms6c', Ms6cRescheduling::class);
        Livewire::component('release.ship-days', ShipDays::class);
        Livewire::component('release.reports', ReleaseReports::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOldRelease::class]);
        }
    }
}

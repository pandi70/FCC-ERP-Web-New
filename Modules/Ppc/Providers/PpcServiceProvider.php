<?php

namespace Modules\Ppc\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Ppc\Console\ImportOldPpc;
use Modules\Ppc\Livewire\Orders;
use Modules\Ppc\Livewire\PaintIndex;
use Modules\Ppc\Livewire\PaintInstruments;
use Modules\Ppc\Livewire\PpcMasters;
use Modules\Ppc\Livewire\PpcReports;
use Modules\Ppc\Livewire\Rescheduling;
use Modules\Ppc\Livewire\Resources;
use Modules\Ppc\Livewire\ValidationPlan;

/** PPC (desktop "09.PPC"): production orders, paint index, validation plan, resources, MS-5C. Plan: docs/PLAN-Quality-Stores-PPC-Release.md */
class PpcServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'ppc';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        parent::register();

        if (! $this->app->configurationIsCached()) {
            config()->set('fcc_ppc', require $this->path().'/config/ppc.php');
            config()->set('fcc_ppc_masters', require $this->path().'/config/masters.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        foreach (['orders' => Orders::class, 'paint-index' => PaintIndex::class, 'validation-plan' => ValidationPlan::class, 'resources' => Resources::class, 'rescheduling' => Rescheduling::class,
            'masters' => PpcMasters::class, 'paint-instruments' => PaintInstruments::class, 'reports' => PpcReports::class] as $name => $class) {
            Livewire::component("ppc.{$name}", $class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOldPpc::class]);
        }
    }
}

<?php

namespace Modules\Assembly\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Assembly\Console\ImportOldRunningCards;
use Modules\Assembly\Livewire\Aans;
use Modules\Assembly\Livewire\PackingBoxReady;
use Modules\Assembly\Livewire\Reports;
use Modules\Assembly\Livewire\RunningCard;
use Modules\Assembly\Livewire\TestCertificate;
use Modules\Assembly\Livewire\TpiSchedule;
use Modules\Assembly\Livewire\WipDetails;

/** Assembly (desktop Assembly menu, AAN in Quality and Stores, TPI schedule, running card and WIP). Plan: docs/PLAN-Assembly-Release.md */
class AssemblyServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'assembly';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        parent::register();

        if (! $this->app->configurationIsCached()) {
            config()->set('fcc_assembly', require $this->path().'/config/assembly.php');
            config()->set('fcc_assembly_card', require $this->path().'/config/running_card.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        Livewire::component('assembly.aans', Aans::class);
        Livewire::component('assembly.tpi-schedule', TpiSchedule::class);
        Livewire::component('assembly.running-card', RunningCard::class);
        Livewire::component('assembly.wip-details', WipDetails::class);
        Livewire::component('assembly.test-certificate', TestCertificate::class);
        Livewire::component('assembly.reports', Reports::class);
        Livewire::component('assembly.packing-box-ready', PackingBoxReady::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOldRunningCards::class]);
        }
    }
}

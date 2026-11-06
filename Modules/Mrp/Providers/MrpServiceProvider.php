<?php

namespace Modules\Mrp\Providers;

use App\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;
use Modules\Mrp\Console\ImportOldMrp;
use Modules\Mrp\Console\RunMrp;
use Modules\Mrp\Livewire\IndentList;
use Modules\Mrp\Livewire\MrpDashboard;
use Modules\Mrp\Livewire\ShortageList;

/** MRP (desktop "05.MRP"): nightly shortages and indents. */
class MrpServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'mrp';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function boot(): void
    {
        parent::boot();

        foreach (['dashboard' => MrpDashboard::class, 'shortages' => ShortageList::class, 'indents' => IndentList::class] as $name => $class) {
            Livewire::component("mrp.{$name}", $class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOldMrp::class, RunMrp::class]);
            $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('mrp:run')->dailyAt('02:00'));
        }
    }
}

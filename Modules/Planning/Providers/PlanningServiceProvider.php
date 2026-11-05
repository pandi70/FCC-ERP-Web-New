<?php

namespace Modules\Planning\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Planning\Livewire\ScheduleForm;
use Modules\Planning\Livewire\ScheduleList;

/**
 * Planning & Scheduling, following "CR - Rev 4.4" chapter 4: plans a work order from
 * order to shipment once its contract review is released (desktop CR-Planning).
 */
class PlanningServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'planning';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        parent::register();

        if (! $this->app->configurationIsCached()) {
            config()->set('fcc_planning_milestones', require $this->path().'/config/milestones.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        Livewire::component('planning.schedule-list', ScheduleList::class);
        Livewire::component('planning.schedule-form', ScheduleForm::class);
    }
}

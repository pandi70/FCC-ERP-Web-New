<?php

namespace Modules\Quality\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Quality\Console\ImportOldQuality;
use Modules\Quality\Livewire\Cocs;
use Modules\Quality\Livewire\DcReturnQa;
use Modules\Quality\Livewire\InspectionForm;
use Modules\Quality\Livewire\InspectionList;
use Modules\Quality\Livewire\LineRejectionForm;
use Modules\Quality\Livewire\LineRejectionList;
use Modules\Quality\Livewire\QualityReports;

/** Quality (desktop "07.Quality"): Goods Acceptance Note and its reports. Plan: docs/PLAN-Quality-Stores-PPC-Release.md */
class QualityServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'quality';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        parent::register();

        if (! $this->app->configurationIsCached()) {
            config()->set('fcc_quality', require $this->path().'/config/quality.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        foreach (['cocs' => Cocs::class, 'quality-reports' => QualityReports::class, 'inspection-list' => InspectionList::class, 'inspection-form' => InspectionForm::class, 'dc-return-qa' => DcReturnQa::class, 'line-rejection-list' => LineRejectionList::class, 'line-rejection-form' => LineRejectionForm::class] as $name => $class) {
            Livewire::component("quality.{$name}", $class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOldQuality::class]);
        }
    }
}

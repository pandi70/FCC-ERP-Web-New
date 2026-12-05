<?php

namespace Modules\Bom\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Bom\Console\ClearBomDemo;
use Modules\Bom\Console\ImportDocuments;
use Modules\Bom\Console\ImportMaster;
use Modules\Bom\Console\ImportOldBomHistory;
use Modules\Bom\Console\ImportOldEco;
use Modules\Bom\Console\ImportOldStandards;
use Modules\Bom\Livewire\AssemblyBomForm;
use Modules\Bom\Livewire\AssemblyBomList;
use Modules\Bom\Livewire\BomReports;
use Modules\Bom\Livewire\CostBook;
use Modules\Bom\Livewire\Dars;
use Modules\Bom\Livewire\EcoForm;
use Modules\Bom\Livewire\EcoList;
use Modules\Bom\Livewire\MasterApprovals;
use Modules\Bom\Livewire\MasterForm;
use Modules\Bom\Livewire\MasterImport;
use Modules\Bom\Livewire\MasterList;
use Modules\Bom\Livewire\MasterView;
use Modules\Bom\Livewire\SpecAmendments;
use Modules\Bom\Livewire\StandardTables;
use Modules\Bom\Livewire\TrimDesignations;

/**
 * Bill of Materials (desktop "03. Bill Of Materials"). First part: the masters that BOMs
 * are built from, loaded from the old tables by import, with approval.
 */
class BomServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'bom';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        parent::register();

        if (! $this->app->configurationIsCached()) {
            config()->set('fcc_bom_masters', require $this->path().'/config/masters.php');
            config()->set('fcc_bom_eco', require $this->path().'/config/eco.php');
            config()->set('fcc_bom_std_tables', require $this->path().'/config/std_tables.php');
            config()->set('fcc_bom_trim', require $this->path().'/config/trim.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        Livewire::component('bom.master-list', MasterList::class);
        Livewire::component('bom.master-view', MasterView::class);
        Livewire::component('bom.master-import', MasterImport::class);
        Livewire::component('bom.master-form', MasterForm::class);
        Livewire::component('bom.master-approvals', MasterApprovals::class);
        Livewire::component('bom.spec-amendments', SpecAmendments::class);
        Livewire::component('bom.assembly-list', AssemblyBomList::class);
        Livewire::component('bom.assembly-form', AssemblyBomForm::class);
        Livewire::component('bom.reports', BomReports::class);
        Livewire::component('bom.eco-list', EcoList::class);
        Livewire::component('bom.eco-form', EcoForm::class);
        Livewire::component('bom.dars', Dars::class);
        Livewire::component('bom.standard-tables', StandardTables::class);
        Livewire::component('bom.trim-designations', TrimDesignations::class);
        Livewire::component('bom.cost-book', CostBook::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ImportDocuments::class, ImportMaster::class, ImportOldBomHistory::class, ImportOldEco::class, ImportOldStandards::class, ClearBomDemo::class]);
        }
    }
}

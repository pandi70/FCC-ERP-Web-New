<?php

namespace Modules\Bom\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Bom\Console\ImportDocuments;
use Modules\Bom\Console\ImportMaster;
use Modules\Bom\Livewire\MasterApprovals;
use Modules\Bom\Livewire\MasterForm;
use Modules\Bom\Livewire\MasterImport;
use Modules\Bom\Livewire\MasterList;
use Modules\Bom\Livewire\MasterView;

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

        if ($this->app->runningInConsole()) {
            $this->commands([ImportDocuments::class, ImportMaster::class]);
        }
    }
}

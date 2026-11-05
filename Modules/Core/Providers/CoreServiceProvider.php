<?php

namespace Modules\Core\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Core\Console\ImportCustomers;
use Modules\Core\Console\ImportEmployees;
use Modules\Core\Console\ImportLookup;
use Modules\Core\Livewire\CustomerForm;
use Modules\Core\Livewire\CustomerList;
use Modules\Core\Livewire\LookupManager;
use Modules\Core\Livewire\RoleForm;
use Modules\Core\Livewire\UserForm;
use Modules\Core\Livewire\UserList;

/**
 * Core module: Masters (customers, lookups) and administration (users, roles).
 */
class CoreServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'core';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        parent::register();

        if (! $this->app->configurationIsCached()) {
            config()->set('fcc_lookups', require $this->path().'/config/lookups.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        Livewire::component('core.customer-list', CustomerList::class);
        Livewire::component('core.customer-form', CustomerForm::class);
        Livewire::component('core.lookup-manager', LookupManager::class);
        Livewire::component('core.user-list', UserList::class);
        Livewire::component('core.user-form', UserForm::class);
        Livewire::component('core.role-form', RoleForm::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ImportCustomers::class, ImportEmployees::class, ImportLookup::class]);
        }
    }
}

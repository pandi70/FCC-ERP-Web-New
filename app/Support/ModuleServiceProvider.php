<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base provider for an ERP module in Modules/<Name>.
 *
 * Loads by convention:
 *   config/menu.php         -> config('fcc_menu.<key>')        sidebar groups
 *   config/permissions.php  -> config('fcc_permissions.<key>') permission => description
 *   routes/web.php          -> under the web + auth middleware
 *   resources/views         -> view namespace '<key>::'
 *   database/migrations
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Short lower-case module key, e.g. 'core' or 'sales'. */
    abstract protected function key(): string;

    /** Absolute path of the module folder. */
    abstract protected function path(): string;

    public function register(): void
    {
        foreach (['menu' => 'fcc_menu', 'permissions' => 'fcc_permissions'] as $file => $root) {
            $configFile = $this->path().'/config/'.$file.'.php';
            if (is_file($configFile) && ! $this->app->configurationIsCached()) {
                config()->set($root.'.'.$this->key(), require $configFile);
            }
        }
    }

    public function boot(): void
    {
        $this->loadViewsFrom($this->path().'/resources/views', $this->key());
        $this->loadMigrationsFrom($this->path().'/database/migrations');

        if (! $this->app->routesAreCached() && is_file($this->path().'/routes/web.php')) {
            Route::middleware(['web', 'auth'])->group($this->path().'/routes/web.php');
        }
    }
}

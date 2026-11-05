<?php

namespace App\Providers;

use App\Support\Menu;
use App\Support\NumberingService;
use App\Support\UnitContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(UnitContext::class);
        $this->app->singleton(NumberingService::class);
        $this->app->singleton(Menu::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Catch typos in attribute names and accidental lazy loading during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // The Administrator role may do everything.
        Gate::before(fn ($user) => $user->hasRole(config('fcc.admin_role')) ? true : null);

        View::composer(['layouts.app', 'home'], function ($view) {
            $view->with('menu', app(Menu::class)->for(auth()->user()))
                ->with('moduleName', app(Menu::class)->moduleName())
                ->with('unitName', app(UnitContext::class)->name());
        });
    }
}

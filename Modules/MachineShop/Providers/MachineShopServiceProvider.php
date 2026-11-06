<?php

namespace Modules\MachineShop\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\MachineShop\Console\ImportOldMachineShop;
use Modules\MachineShop\Livewire\LogSheet;
use Modules\MachineShop\Livewire\ShopMasters;
use Modules\MachineShop\Livewire\ShopOrderForm;
use Modules\MachineShop\Livewire\ShopOrderList;
use Modules\MachineShop\Livewire\ShopOrderView;
use Modules\MachineShop\Livewire\Srns;
use Modules\MachineShop\Livewire\WpsMasters;

/** Machine Shop (desktop "11.MachineShop" and the VB6 shop order screens): shop orders, daily log, SRN, WPS masters. */
class MachineShopServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'machineshop';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function boot(): void
    {
        parent::boot();

        foreach (['order-list' => ShopOrderList::class, 'order-form' => ShopOrderForm::class, 'order-view' => ShopOrderView::class, 'log-sheet' => LogSheet::class, 'srns' => Srns::class, 'masters' => ShopMasters::class, 'wps' => WpsMasters::class] as $name => $class) {
            Livewire::component("machineshop.{$name}", $class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOldMachineShop::class]);
        }
    }
}

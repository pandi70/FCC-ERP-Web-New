<?php

namespace Modules\Purchase\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Purchase\Livewire\OrderApprovals;
use Modules\Purchase\Livewire\OrderForm;
use Modules\Purchase\Livewire\OrderList;
use Modules\Purchase\Livewire\OrderView;
use Modules\Purchase\Livewire\PriceForm;
use Modules\Purchase\Livewire\PriceList;
use Modules\Purchase\Livewire\SupplierForm;
use Modules\Purchase\Livewire\SupplierList;

/**
 * Purchase (desktop "06.Purchase"): supplier master, supplier prices and lead times,
 * purchase orders with approval.
 */
class PurchaseServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'purchase';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        parent::register();

        if (! $this->app->configurationIsCached()) {
            config()->set('fcc_purchase', require $this->path().'/config/purchase.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        foreach ([
            'supplier-list' => SupplierList::class, 'supplier-form' => SupplierForm::class,
            'price-list' => PriceList::class, 'price-form' => PriceForm::class,
            'order-list' => OrderList::class, 'order-form' => OrderForm::class, 'order-view' => OrderView::class,
            'order-approvals' => OrderApprovals::class,
        ] as $name => $class) {
            Livewire::component("purchase.{$name}", $class);
        }
    }
}

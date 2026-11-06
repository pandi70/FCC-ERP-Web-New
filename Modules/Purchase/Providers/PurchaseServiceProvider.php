<?php

namespace Modules\Purchase\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Purchase\Console\ImportOldPurchase;
use Modules\Purchase\Console\ImportOldPurchaseForms;
use Modules\Purchase\Livewire\AdvancePayments;
use Modules\Purchase\Livewire\Evaluations;
use Modules\Purchase\Livewire\Expediting;
use Modules\Purchase\Livewire\FailureAnalyses;
use Modules\Purchase\Livewire\LeadTimes;
use Modules\Purchase\Livewire\OrderApprovals;
use Modules\Purchase\Livewire\OrderForm;
use Modules\Purchase\Livewire\OrderList;
use Modules\Purchase\Livewire\OrderView;
use Modules\Purchase\Livewire\PartGroupAssignment;
use Modules\Purchase\Livewire\PriceForm;
use Modules\Purchase\Livewire\PriceList;
use Modules\Purchase\Livewire\PurchaseMasters;
use Modules\Purchase\Livewire\PurchaseReports;
use Modules\Purchase\Livewire\ResourceMaps;
use Modules\Purchase\Livewire\Rfqs;
use Modules\Purchase\Livewire\SubcontractOrders;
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
            config()->set('fcc_purchase_masters', require $this->path().'/config/masters.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        foreach ([
            'supplier-list' => SupplierList::class, 'supplier-form' => SupplierForm::class,
            'price-list' => PriceList::class, 'price-form' => PriceForm::class,
            'subcontract-orders' => SubcontractOrders::class, 'order-list' => OrderList::class, 'order-form' => OrderForm::class, 'order-view' => OrderView::class,
            'order-approvals' => OrderApprovals::class,
            'masters' => PurchaseMasters::class, 'part-group-assignment' => PartGroupAssignment::class,
            'expediting' => Expediting::class, 'evaluations' => Evaluations::class,
            'lead-times' => LeadTimes::class, 'resource-maps' => ResourceMaps::class,
            'advance-payments' => AdvancePayments::class, 'rfqs' => Rfqs::class, 'failure-analyses' => FailureAnalyses::class, 'reports' => PurchaseReports::class,
        ] as $name => $class) {
            Livewire::component("purchase.{$name}", $class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOldPurchase::class, ImportOldPurchaseForms::class]);
        }
    }
}

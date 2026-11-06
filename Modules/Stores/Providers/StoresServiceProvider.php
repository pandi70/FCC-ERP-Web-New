<?php

namespace Modules\Stores\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Stores\Console\ImportOldLastMoved;
use Modules\Stores\Console\ImportOldStores;
use Modules\Stores\Console\ImportOldStoresOutward;
use Modules\Stores\Livewire\AssemblyOrders;
use Modules\Stores\Livewire\DcForm;
use Modules\Stores\Livewire\DcList;
use Modules\Stores\Livewire\DcView;
use Modules\Stores\Livewire\EndBits;
use Modules\Stores\Livewire\FgComponents;
use Modules\Stores\Livewire\GrnForm;
use Modules\Stores\Livewire\GrnList;
use Modules\Stores\Livewire\GrnView;
use Modules\Stores\Livewire\InventoryAccuracy;
use Modules\Stores\Livewire\IssueSlips;
use Modules\Stores\Livewire\PartChanges;
use Modules\Stores\Livewire\ProductLedger;
use Modules\Stores\Livewire\ReturnNotes;
use Modules\Stores\Livewire\StockClosing;
use Modules\Stores\Livewire\StockList;
use Modules\Stores\Livewire\StoresReports;
use Modules\Stores\Livewire\UnitTransfers;
use Modules\Stores\Livewire\ValueClosing;

/** Stores (desktop "08.Stores"): goods inward and outward, stock, month end. Plan: docs/PLAN-Quality-Stores-PPC-Release.md */
class StoresServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'stores';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        parent::register();

        if (! $this->app->configurationIsCached()) {
            config()->set('fcc_stores', require $this->path().'/config/stores.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        foreach ([
            'grn-list' => GrnList::class, 'grn-form' => GrnForm::class, 'grn-view' => GrnView::class,
            'assembly-orders' => AssemblyOrders::class, 'fg-components' => FgComponents::class, 'unit-transfers' => UnitTransfers::class,
            'issue-slips' => IssueSlips::class, 'return-notes' => ReturnNotes::class, 'dc-list' => DcList::class, 'dc-form' => DcForm::class, 'dc-view' => DcView::class,
            'inventory-accuracy' => InventoryAccuracy::class, 'part-changes' => PartChanges::class, 'end-bits' => EndBits::class,
            'stock-list' => StockList::class, 'product-ledger' => ProductLedger::class, 'stock-closing' => StockClosing::class,
            'value-closing' => ValueClosing::class, 'stores-reports' => StoresReports::class,
        ] as $name => $class) {
            Livewire::component("stores.{$name}", $class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOldStores::class, ImportOldStoresOutward::class, ImportOldLastMoved::class]);
        }
    }
}

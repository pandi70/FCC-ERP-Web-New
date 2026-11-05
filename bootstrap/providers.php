<?php

use App\Providers\AppServiceProvider;
use Modules\Bom\Providers\BomServiceProvider;
use Modules\Core\Providers\CoreServiceProvider;
use Modules\Planning\Providers\PlanningServiceProvider;
use Modules\Purchase\Providers\PurchaseServiceProvider;
use Modules\Sales\Providers\SalesServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    SalesServiceProvider::class,
    PlanningServiceProvider::class,
    BomServiceProvider::class,
    PurchaseServiceProvider::class,
];

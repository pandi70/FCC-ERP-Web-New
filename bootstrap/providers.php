<?php

use App\Providers\AppServiceProvider;
use Modules\Assembly\Providers\AssemblyServiceProvider;
use Modules\Bom\Providers\BomServiceProvider;
use Modules\Core\Providers\CoreServiceProvider;
use Modules\MachineShop\Providers\MachineShopServiceProvider;
use Modules\Mrp\Providers\MrpServiceProvider;
use Modules\Planning\Providers\PlanningServiceProvider;
use Modules\Ppc\Providers\PpcServiceProvider;
use Modules\Purchase\Providers\PurchaseServiceProvider;
use Modules\Quality\Providers\QualityServiceProvider;
use Modules\Release\Providers\ReleaseServiceProvider;
use Modules\Sales\Providers\SalesServiceProvider;
use Modules\Stores\Providers\StoresServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    SalesServiceProvider::class,
    PlanningServiceProvider::class,
    BomServiceProvider::class,
    PurchaseServiceProvider::class,
    StoresServiceProvider::class,
    QualityServiceProvider::class,
    MrpServiceProvider::class,
    MachineShopServiceProvider::class,
    PpcServiceProvider::class,
    AssemblyServiceProvider::class,
    ReleaseServiceProvider::class,
];

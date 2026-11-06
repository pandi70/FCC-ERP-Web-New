<?php

namespace Modules\Stores\Livewire;

use Modules\Stores\Services\StoresReportService;

/** Stores Reports and Stock Reports. */
class StoresReports extends ReportScreen
{
    protected function service(): object
    {
        return app(StoresReportService::class);
    }

    protected function permission(): string
    {
        return 'stores.view';
    }
}

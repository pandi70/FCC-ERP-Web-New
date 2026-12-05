<?php

namespace Modules\Bom\Livewire;

use Modules\Bom\Services\BomReportService;
use Modules\Stores\Livewire\ReportScreen;

/** BOM reports. */
class BomReports extends ReportScreen
{
    protected function service(): object
    {
        return app(BomReportService::class);
    }

    protected function permission(): string
    {
        return 'bom.assembly.view';
    }
}

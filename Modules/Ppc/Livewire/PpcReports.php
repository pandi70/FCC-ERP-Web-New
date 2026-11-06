<?php

namespace Modules\Ppc\Livewire;

use Modules\Ppc\Services\PpcReportService;
use Modules\Stores\Livewire\ReportScreen;

/** PPC Reports. */
class PpcReports extends ReportScreen
{
    protected function service(): object
    {
        return app(PpcReportService::class);
    }

    protected function permission(): string
    {
        return 'ppc.view';
    }

    protected function monthBlank(): string
    {
        return 'All months';
    }
}

<?php

namespace Modules\Quality\Livewire;

use Modules\Quality\Services\QualityReportService;
use Modules\Stores\Livewire\ReportScreen;

/** Quality Reports and GRN Status to Suppliers. */
class QualityReports extends ReportScreen
{
    protected function service(): object
    {
        return app(QualityReportService::class);
    }

    protected function permission(): string
    {
        return 'quality.view';
    }
}

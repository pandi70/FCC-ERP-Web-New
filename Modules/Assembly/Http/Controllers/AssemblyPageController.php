<?php

namespace Modules\Assembly\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\UnitContext;
use Illuminate\View\View;
use Modules\Assembly\Services\CertificateService;

class AssemblyPageController extends Controller
{
    /** @param array<string, mixed> $params */
    public function screen(string $title, string $component, array $params = []): View
    {
        return view('assembly::pages.page', ['title' => $title, 'component' => $component, 'params' => $params]);
    }

    public function runningCardPrint(string $serial, CertificateService $vtc): View
    {
        return view('assembly::print.running-card', $vtc->printData(app(UnitContext::class)->id(), $serial));
    }

    public function certificatePrint(string $serial, CertificateService $vtc): View
    {
        $data = $vtc->printData(app(UnitContext::class)->id(), $serial);
        abort_if($data['vtc'] === null, 404);

        return view('assembly::print.test-certificate', $data);
    }
}

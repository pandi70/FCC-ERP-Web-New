<?php

use Illuminate\Support\Facades\Route;
use Modules\Assembly\Http\Controllers\AssemblyPageController as Page;

// Loaded by AssemblyServiceProvider inside the web + auth middleware group.

Route::prefix('assembly')->name('assembly.')->group(function () {
    foreach ([
        ['inspection-requests', 'air', 'Assembly Inspection Request', 'assembly.aans', ['mode' => 'air']],
        ['aan-quality', 'aan-quality', 'Assembly Acceptance Note (Quality)', 'assembly.aans', ['mode' => 'quality']],
        ['aan-stores', 'aan-stores', 'Assembly Acceptance Note (Stores)', 'assembly.aans', ['mode' => 'stores']],
        ['tpi-schedule', 'tpi', 'TPI Schedule', 'assembly.tpi-schedule', []],
        ['running-card', 'running-card', 'Assembly Running Card', 'assembly.running-card', []],
        ['wip', 'wip', 'Assembly WIP', 'assembly.wip-details', []],
        ['test-certificates', 'vtc', 'Valve Test Certificate', 'assembly.test-certificate', []],
        ['reports', 'reports', 'Assembly Reports', 'assembly.reports', []],
        ['packing-box-ready', 'packing-box', 'Packing Box Ready', 'assembly.packing-box-ready', []],
    ] as [$path, $name, $title, $component, $params]) {
        Route::get("/{$path}", [Page::class, 'screen'])->name($name)->defaults('title', $title)->defaults('component', $component)->defaults('params', $params)->can('assembly.view');
    }

    Route::get('/running-card/{serial}/print', [Page::class, 'runningCardPrint'])->name('running-card.print')->can('assembly.view');
    Route::get('/test-certificates/{serial}/print', [Page::class, 'certificatePrint'])->name('vtc.print')->can('assembly.view');
});

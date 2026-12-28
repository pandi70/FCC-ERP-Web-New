<?php

use Illuminate\Support\Facades\Route;
use Modules\Release\Http\Controllers\ReleasePageController as Page;

// Loaded by ReleaseServiceProvider inside the web + auth middleware group.

Route::prefix('release')->name('release.')->group(function () {
    foreach ([
        ['shipment-lot', 'shipment-lot', 'Shipment Lot', 'release.shipment-lots'],
        ['ms6c', 'ms6c', 'Rescheduling MS-6C', 'release.ms6c'],
        ['ship-days', 'ship-days', 'FG to Ship Days', 'release.ship-days'],
        ['reports', 'reports', 'Product Release Reports', 'release.reports'],
    ] as [$path, $name, $title, $component]) {
        Route::get("/{$path}", [Page::class, 'screen'])->name($name)->defaults('title', $title)->defaults('component', $component)->can('release.view');
    }
});

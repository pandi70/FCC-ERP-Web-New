<?php

use Illuminate\Support\Facades\Route;
use Modules\Planning\Http\Controllers\PlanningPageController as Page;

// Loaded by PlanningServiceProvider inside the web + auth middleware group.

Route::prefix('planning')->name('planning.')->group(function () {
    // 4.1 Order to shipment: manufacturing schedule
    Route::get('/schedules', [Page::class, 'schedules'])->name('schedules.index')->can('planning.schedule.view');
    Route::get('/schedules/{workOrder}', [Page::class, 'schedule'])->name('schedules.show')->can('planning.schedule.view');
    Route::get('/schedules/{workOrder}/template', [Page::class, 'template'])->name('schedules.template')->can('planning.schedule.update');
});

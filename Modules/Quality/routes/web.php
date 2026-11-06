<?php

use Illuminate\Support\Facades\Route;
use Modules\Quality\Http\Controllers\QualityPageController as Page;

// Loaded by QualityServiceProvider inside the web + auth middleware group.

Route::prefix('quality')->name('quality.')->group(function () {
    Route::get('/inspections', [Page::class, 'screen'])->name('inspections.index')->defaults('title', 'Goods Acceptance Note')->defaults('component', 'quality.inspection-list')->can('quality.view');
    Route::get('/dc-returns', [Page::class, 'screen'])->name('dc-returns')->defaults('title', 'DC Return QA')->defaults('component', 'quality.dc-return-qa')->can('quality.view');
    Route::get('/line-rejections', [Page::class, 'screen'])->name('line-rejections.index')->defaults('title', 'Line Rejection')->defaults('component', 'quality.line-rejection-list')->can('quality.view');
    Route::get('/line-rejections/new', [Page::class, 'screen'])->name('line-rejections.create')->defaults('title', 'New Line Rejection')->defaults('component', 'quality.line-rejection-form')->can('quality.lr.raise');
    Route::get('/line-rejections/{lr}', [Page::class, 'lineRejection'])->name('line-rejections.show')->whereNumber('lr')->can('quality.view');
    Route::get('/cocs', [Page::class, 'screen'])->name('cocs')->defaults('title', 'Certificate of Conformity')->defaults('component', 'quality.cocs')->can('quality.view');
    Route::get('/cocs/{coc}/print', [Page::class, 'cocPrint'])->name('cocs.print')->whereNumber('coc')->can('quality.view');
    Route::get('/reports', [Page::class, 'screen'])->name('reports')->defaults('title', 'Quality Reports')->defaults('component', 'quality.quality-reports')->can('quality.view');
    Route::get('/inspections/{grn}', [Page::class, 'inspection'])->name('inspections.edit')->whereNumber('grn')->can('quality.gan.manage');
});

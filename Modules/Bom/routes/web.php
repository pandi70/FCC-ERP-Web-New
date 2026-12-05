<?php

use Illuminate\Support\Facades\Route;
use Modules\Bom\Http\Controllers\BomPageController as Page;
use Modules\Bom\Livewire\MasterForm;
use Modules\Bom\Support\BomMasters;

// Loaded by BomServiceProvider inside the web + auth middleware group.

Route::prefix('bom')->name('bom.')->group(function () {
    Route::get('/spec-amendments', [Page::class, 'specAmendments'])->name('spec-amendments')->can('bom.assembly.view');
    Route::get('/assembly-boms', [Page::class, 'assemblyList'])->name('assembly.index')->can('bom.assembly.view');
    Route::get('/assembly-boms/{bomNo}/print', [Page::class, 'assemblyPrint'])->name('assembly.print')->can('bom.assembly.view');
    Route::get('/assembly-boms/{bomNo}', [Page::class, 'assembly'])->name('assembly.show')->can('bom.assembly.view');
    Route::get('/reports', [Page::class, 'reports'])->name('reports')->can('bom.assembly.view');
    Route::get('/import', [Page::class, 'import'])->name('import')->can('bom.masters.import');
    Route::get('/approvals', [Page::class, 'approvals'])->name('approvals')->can('bom.masters.approve');

    // One list per master: bom.part-codes, bom.material-codes, ...
    foreach (array_keys(BomMasters::all()) as $master) {
        Route::get("/{$master}", [Page::class, 'list'])->name($master)->defaults('master', $master)->can('bom.masters.view');
    }
    $editable = implode('|', MasterForm::EDITABLE);
    Route::get('/{master}/new', [Page::class, 'create'])->name('create')->where('master', $editable)->can('bom.masters.create');
    Route::get('/{master}/{id}/edit', [Page::class, 'edit'])->name('edit')->where('master', $editable)->whereNumber('id')->can('bom.masters.update');
    Route::get('/{master}/{id}', [Page::class, 'show'])->name('show')->whereNumber('id')->can('bom.masters.view');
});

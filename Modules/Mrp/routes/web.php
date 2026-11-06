<?php

use Illuminate\Support\Facades\Route;
use Modules\Mrp\Http\Controllers\MrpPageController as Page;

// Loaded by MrpServiceProvider inside the web + auth middleware group.

Route::prefix('mrp')->name('mrp.')->group(function () {
    foreach ([['', 'index', 'MRP Run', 'dashboard'], ['shortages', 'shortages', 'Shortages', 'shortages'], ['indents', 'indents', 'Indents', 'indents']] as [$path, $name, $title, $component]) {
        Route::get("/{$path}", [Page::class, 'screen'])->name($name)->defaults('title', $title)->defaults('component', "mrp.{$component}")->can('mrp.view');
    }
});

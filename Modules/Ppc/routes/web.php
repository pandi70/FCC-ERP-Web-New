<?php

use Illuminate\Support\Facades\Route;
use Modules\Ppc\Http\Controllers\PpcPageController as Page;

// Loaded by PpcServiceProvider inside the web + auth middleware group.

Route::prefix('ppc')->name('ppc.')->group(function () {
    foreach ([
        ['orders', 'orders', 'Production Orders', 'orders'],
        ['paint-index', 'paint-index', 'Paint Index', 'paint-index'],
        ['validation', 'validation', 'Design Validation Plan', 'validation-plan'],
        ['resources', 'resources', 'Manufacturing Resource Plan', 'resources'],
        ['rescheduling', 'rescheduling', 'Rescheduling MS-5C', 'rescheduling'],
        ['masters', 'masters', 'PPC Masters', 'masters'],
        ['paint-instruments', 'paint-instruments', 'Paint Instrument Details', 'paint-instruments'],
        ['reports', 'reports', 'PPC Reports', 'reports'],
    ] as [$path, $name, $title, $component]) {
        Route::get("/{$path}", [Page::class, 'screen'])->name($name)->defaults('title', $title)->defaults('component', "ppc.{$component}")->can('ppc.view');
    }
    Route::get('/orders/{order}/print', [Page::class, 'orderPrint'])->name('orders.print')->whereNumber('order')->can('ppc.view');
});

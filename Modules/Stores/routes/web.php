<?php

use Illuminate\Support\Facades\Route;
use Modules\Stores\Http\Controllers\StoresPageController as Page;

// Loaded by StoresServiceProvider inside the web + auth middleware group.

Route::prefix('stores')->name('stores.')->group(function () {
    foreach ([
        ['grns', 'grns.index', 'Goods Receipt Notes', 'grn-list', 'stores.view'],
        ['grns/new', 'grns.create', 'New Goods Receipt Note', 'grn-form', 'stores.grn.create'],
        ['assembly-orders', 'assembly-orders', 'Assembly Order', 'assembly-orders', 'stores.view'],
        ['fg-components', 'fg', 'Finish Goods to Components', 'fg-components', 'stores.view'],
        ['unit-transfers', 'unit-transfers', 'Internal Unit Stock Transfer', 'unit-transfers', 'stores.view'],
        ['issues', 'issues', 'Issue Slip', 'issue-slips', 'stores.view'],
        ['returns', 'returns', 'Return Note', 'return-notes', 'stores.view'],
        ['dcs', 'dcs.index', 'Delivery Challans', 'dc-list', 'stores.view'],
        ['dcs/new', 'dcs.create', 'New Delivery Challan', 'dc-form', 'stores.dc'],
        ['accuracy', 'accuracy', 'Inventory Accuracy', 'inventory-accuracy', 'stores.view'],
        ['part-changes', 'part-changes', 'Change Part Number', 'part-changes', 'stores.view'],
        ['end-bits', 'end-bits', 'End Bits', 'end-bits', 'stores.view'],
        ['stock', 'stock', 'View Stock', 'stock-list', 'stores.view'],
        ['ledger', 'ledger', 'Product Ledger', 'product-ledger', 'stores.view'],
        ['closing', 'closing', 'Store Stock Closing', 'stock-closing', 'stores.close'],
        ['value-closing', 'value-closing', 'Monthly Value Closing', 'value-closing', 'stores.close'],
        ['reports', 'reports', 'Stores Reports', 'stores-reports', 'stores.view'],
    ] as [$path, $name, $title, $component, $permission]) {
        Route::get("/{$path}", [Page::class, 'screen'])->name($name)->defaults('title', $title)->defaults('component', "stores.{$component}")->can($permission);
    }
    Route::get('/assembly-orders/{issNo}/print', [Page::class, 'assemblyPrint'])->name('assembly-orders.print')->can('stores.view');
    Route::get('/dcs/{dc}', [Page::class, 'dc'])->name('dcs.show')->whereNumber('dc')->can('stores.view');
    Route::get('/dcs/{dc}/print', [Page::class, 'dcPrint'])->name('dcs.print')->whereNumber('dc')->can('stores.view');
    Route::get('/grns/{grn}', [Page::class, 'grn'])->name('grns.show')->whereNumber('grn')->can('stores.view');
});

<?php

use Illuminate\Support\Facades\Route;
use Modules\Purchase\Http\Controllers\PurchasePageController as Page;

// Loaded by PurchaseServiceProvider inside the web + auth middleware group.

Route::prefix('purchase')->name('purchase.')->group(function () {
    Route::get('/suppliers', [Page::class, 'suppliers'])->name('suppliers.index')->can('purchase.suppliers.view');
    Route::get('/suppliers/new', [Page::class, 'supplierForm'])->name('suppliers.create')->can('purchase.suppliers.manage');
    Route::get('/suppliers/{supplier}', [Page::class, 'supplierForm'])->name('suppliers.edit')->can('purchase.suppliers.view');

    Route::get('/prices', [Page::class, 'prices'])->name('prices.index')->can('purchase.suppliers.view');
    Route::get('/prices/new', [Page::class, 'priceForm'])->name('prices.create')->can('purchase.suppliers.manage');
    Route::get('/prices/{price}', [Page::class, 'priceForm'])->name('prices.edit')->can('purchase.suppliers.manage');

    Route::get('/orders', [Page::class, 'orders'])->name('orders.index')->can('purchase.orders.view');
    Route::get('/orders/new', [Page::class, 'orderForm'])->name('orders.create')->can('purchase.orders.create');
    Route::get('/orders/{order}', [Page::class, 'order'])->name('orders.show')->can('purchase.orders.view');
    Route::get('/orders/{order}/edit', [Page::class, 'orderForm'])->name('orders.edit')->can('purchase.orders.create');
    Route::get('/orders/{order}/print', [Page::class, 'print'])->name('orders.print')->can('purchase.orders.view');

    Route::get('/approval', [Page::class, 'approvals'])->name('approvals')->can('purchase.orders.approve');
});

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

    Route::get('/subcontract', fn () => view('stores::pages.page', ['title' => 'Sub-contract Order Placement', 'component' => 'purchase.subcontract-orders', 'params' => []]))->name('subcontract')->can('purchase.orders.view');
    Route::get('/orders', [Page::class, 'orders'])->name('orders.index')->can('purchase.orders.view');
    Route::get('/orders/new', [Page::class, 'orderForm'])->name('orders.create')->can('purchase.orders.create');
    Route::get('/orders/{order}', [Page::class, 'order'])->name('orders.show')->can('purchase.orders.view');
    Route::get('/orders/{order}/edit', [Page::class, 'orderForm'])->name('orders.edit')->can('purchase.orders.create');
    Route::get('/orders/{order}/print', [Page::class, 'print'])->name('orders.print')->can('purchase.orders.view');
    Route::get('/orders/{order}/pdf', [Page::class, 'pdf'])->name('orders.pdf')->can('purchase.orders.view');

    Route::get('/approval', [Page::class, 'approvals'])->name('approvals')->can('purchase.orders.approve');

    // Other desktop Purchase forms: one page each, the component does the work
    foreach ([
        'masters' => ['Purchase Masters', 'masters', 'purchase.suppliers.view'],
        'part-groups' => ['Part Group Assignment', 'part-group-assignment', 'purchase.suppliers.view'],
        'expediting' => ['Supplier OA & Delivery Date', 'expediting', 'purchase.orders.view'],
        'evaluations' => ['Supplier Evaluation', 'evaluations', 'purchase.suppliers.view'],
        'lead-times' => ['MOQ | EOQ | ROL', 'lead-times', 'purchase.suppliers.view'],
        'resource-maps' => ['Resource Part Mapping', 'resource-maps', 'purchase.suppliers.view'],
        'advance-payments' => ['Advance Payment', 'advance-payments', 'purchase.orders.view'],
        'rfqs' => ['Request for Quotation', 'rfqs', 'purchase.orders.view'],
        'failure-analysis' => ['Failure Analysis', 'failure-analyses', 'purchase.orders.view'],
        'reports' => ['Purchase Reports', 'reports', 'purchase.orders.view'],
    ] as $path => [$title, $component, $permission]) {
        Route::get("/{$path}", [Page::class, 'screen'])->name($path)->defaults('title', $title)->defaults('component', "purchase.{$component}")->can($permission);
    }
    Route::get('/rfqs/{rfq}/print', [Page::class, 'printRfq'])->name('rfqs.print')->whereNumber('rfq')->can('purchase.orders.view');
});

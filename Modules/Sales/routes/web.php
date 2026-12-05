<?php

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\Controllers\SalesPageController as Page;

// Loaded by SalesServiceProvider inside the web + auth middleware group.
// Structure follows CR Rev 4.4: Pre-order (quote customer, quote register, OA) and
// project management (work orders, contract review, approval).

Route::prefix('sales')->name('sales.')->group(function () {
    Route::get('/', [Page::class, 'overview'])->name('index')->can('sales.access');

    // 2.1.1 Quote customer
    Route::get('/quote-customers', [Page::class, 'quoteCustomers'])->name('quote-customers.index')->can('sales.quote-customers.view');
    Route::get('/quote-customers/new', [Page::class, 'quoteCustomerCreate'])->name('quote-customers.create')->can('sales.quote-customers.create');
    Route::get('/quote-customers/{quoteCustomer}', [Page::class, 'quoteCustomerEdit'])->name('quote-customers.edit')->can('sales.quote-customers.view');

    // 2.2 Quote register
    Route::get('/quotes', [Page::class, 'quotes'])->name('quotes.index')->can('sales.quotes.view');
    Route::get('/quotes/new', [Page::class, 'quoteCreate'])->name('quotes.create')->can('sales.quotes.create');
    Route::get('/quotes/{quote}', [Page::class, 'quoteEdit'])->name('quotes.edit')->can('sales.quotes.view');

    // 2.3 Order acknowledgement (creates the work order)
    Route::get('/order-acknowledgement', [Page::class, 'acknowledgements'])->name('oa.index')->can('sales.oa.view');
    Route::get('/order-acknowledgement/new', [Page::class, 'acknowledgementCreate'])->name('oa.create')->can('sales.oa.create');
    Route::get('/order-acknowledgement/{workOrder}', [Page::class, 'acknowledgementEdit'])->name('oa.edit')->can('sales.oa.view');
    Route::get('/order-acknowledgement/{workOrder}/print', [Page::class, 'acknowledgementPrint'])->name('oa.print')->can('sales.oa.view');

    // Work order status
    Route::get('/work-orders', [Page::class, 'workOrders'])->name('work-orders.index')->can('sales.work-orders.view');

    // 2.4 Contract review
    Route::get('/contract-review', [Page::class, 'contractReviews'])->name('croe.index')->can('sales.croe.view');
    Route::get('/contract-review/approval', [Page::class, 'approvals'])->name('croe.approvals')->can('sales.croe.approve');
    Route::get('/contract-review/{workOrder}', [Page::class, 'contractReview'])->name('croe.show')->can('sales.croe.view');
    Route::get('/contract-review/{workOrder}/documents', [Page::class, 'contractReviewDocuments'])->name('croe.documents')->can('sales.croe.view');
    Route::get('/contract-review/{workOrder}/serial-template', [Page::class, 'serialTemplate'])->name('croe.template')->can('sales.croe.update');
    Route::get('/contract-review/{workOrder}/price-template', [Page::class, 'priceTemplate'])->name('croe.price-template')->can('sales.croe.update');
});

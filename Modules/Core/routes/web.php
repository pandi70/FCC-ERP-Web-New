<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\PageController;

// Loaded by CoreServiceProvider inside the web + auth middleware group.

Route::prefix('masters')->name('core.')->group(function () {
    Route::get('/customers', [PageController::class, 'customers'])->name('customers.index')->can('core.customers.view');
    Route::get('/customers/new', [PageController::class, 'customerCreate'])->name('customers.create')->can('core.customers.create');
    Route::get('/customers/{customer}', [PageController::class, 'customerEdit'])->name('customers.edit')->can('core.customers.view');

    Route::get('/lookups', [PageController::class, 'lookups'])->name('lookups.index')->can('core.lookups.manage');
});

Route::prefix('admin')->name('core.')->group(function () {
    Route::get('/users', [PageController::class, 'users'])->name('users.index')->can('core.users.manage');
    Route::get('/users/new', [PageController::class, 'userCreate'])->name('users.create')->can('core.users.manage');
    Route::get('/users/{user}', [PageController::class, 'userEdit'])->name('users.edit')->can('core.users.manage');

    Route::get('/roles', [PageController::class, 'roles'])->name('roles.index')->can('core.roles.manage');
});

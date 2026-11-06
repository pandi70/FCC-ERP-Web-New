<?php

use Illuminate\Support\Facades\Route;
use Modules\MachineShop\Http\Controllers\MachineShopPageController as Page;

// Loaded by MachineShopServiceProvider inside the web + auth middleware group.

Route::prefix('machine-shop')->name('machineshop.')->group(function () {
    foreach ([
        ['orders', 'orders.index', 'Shop Orders', 'order-list', 'machineshop.view'],
        ['orders/new', 'orders.create', 'New Shop Order', 'order-form', 'machineshop.order'],
        ['log', 'log', 'Daily Production Log', 'log-sheet', 'machineshop.view'],
        ['srns', 'srns', 'Shop Receipt Note', 'srns', 'machineshop.view'],
        ['masters', 'masters', 'Machines and Operations', 'masters', 'machineshop.view'],
        ['wps', 'wps', 'WPS Masters', 'wps', 'machineshop.view'],
    ] as [$path, $name, $title, $component, $permission]) {
        Route::get("/{$path}", [Page::class, 'screen'])->name($name)->defaults('title', $title)->defaults('component', "machineshop.{$component}")->can($permission);
    }
    Route::get('/orders/{order}', [Page::class, 'order'])->name('orders.show')->whereNumber('order')->can('machineshop.view');
});

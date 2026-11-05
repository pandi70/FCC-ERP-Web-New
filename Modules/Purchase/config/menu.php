<?php

// Purchase, desktop menus Masters / Purchasing Information (Ordering) / Purchasing Control (Approval Process).
return [
    [
        'title' => 'Purchase',
        'items' => [
            ['label' => 'Purchase Orders', 'icon' => 'fa-solid fa-file-invoice-dollar', 'route' => 'purchase.orders.index', 'permission' => 'purchase.orders.view', 'active' => ['purchase.orders.*']],
            ['label' => 'PO Approval', 'icon' => 'fa-solid fa-stamp', 'route' => 'purchase.approvals', 'permission' => 'purchase.orders.approve', 'active' => 'purchase.approvals'],
            ['label' => 'Suppliers', 'icon' => 'fa-solid fa-truck-field', 'route' => 'purchase.suppliers.index', 'permission' => 'purchase.suppliers.view', 'active' => ['purchase.suppliers.*']],
            ['label' => 'Supplier Price & Leadtime', 'icon' => 'fa-solid fa-tags', 'route' => 'purchase.prices.index', 'permission' => 'purchase.suppliers.view', 'active' => ['purchase.prices.*']],
        ],
    ],
];

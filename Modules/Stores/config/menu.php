<?php

// Stores, grouped like the desktop menus.
return [
    [
        'title' => 'Goods Inward',
        'items' => [
            ['label' => 'Goods Receipt Note', 'icon' => 'fa-solid fa-truck-ramp-box', 'route' => 'stores.grns.index', 'permission' => 'stores.view', 'active' => ['stores.grns.*']],
        ],
    ],
    [
        'title' => 'Goods Outward',
        'items' => [
            ['label' => 'Assembly Order', 'icon' => 'fa-solid fa-clipboard-list', 'route' => 'stores.assembly-orders', 'permission' => 'stores.view', 'active' => 'stores.assembly-orders'],
            ['label' => 'Issue Slip', 'icon' => 'fa-solid fa-dolly', 'route' => 'stores.issues', 'permission' => 'stores.view', 'active' => 'stores.issues'],
            ['label' => 'Return Note', 'icon' => 'fa-solid fa-rotate-left', 'route' => 'stores.returns', 'permission' => 'stores.view', 'active' => 'stores.returns'],
            ['label' => 'Delivery Challan', 'icon' => 'fa-solid fa-truck-arrow-right', 'route' => 'stores.dcs.index', 'permission' => 'stores.view', 'active' => ['stores.dcs.*']],
        ],
    ],
    [
        'title' => 'Stock Management',
        'items' => [
            ['label' => 'View Stock', 'icon' => 'fa-solid fa-boxes-stacked', 'route' => 'stores.stock', 'permission' => 'stores.view', 'active' => 'stores.stock'],
            ['label' => 'Product Ledger', 'icon' => 'fa-solid fa-book', 'route' => 'stores.ledger', 'permission' => 'stores.view', 'active' => 'stores.ledger'],
            ['label' => 'FG to Components', 'icon' => 'fa-solid fa-boxes-packing', 'route' => 'stores.fg', 'permission' => 'stores.view', 'active' => 'stores.fg'],
            ['label' => 'Inventory Accuracy', 'icon' => 'fa-solid fa-scale-balanced', 'route' => 'stores.accuracy', 'permission' => 'stores.view', 'active' => 'stores.accuracy'],
            ['label' => 'Change Part Number', 'icon' => 'fa-solid fa-right-left', 'route' => 'stores.part-changes', 'permission' => 'stores.view', 'active' => 'stores.part-changes'],
            ['label' => 'Internal Unit Transfer', 'icon' => 'fa-solid fa-arrow-right-arrow-left', 'route' => 'stores.unit-transfers', 'permission' => 'stores.view', 'active' => 'stores.unit-transfers'],
            ['label' => 'End Bits', 'icon' => 'fa-solid fa-scissors', 'route' => 'stores.end-bits', 'permission' => 'stores.view', 'active' => 'stores.end-bits'],
        ],
    ],
    [
        'title' => 'Month End',
        'items' => [
            ['label' => 'Store Stock Closing', 'icon' => 'fa-solid fa-calendar-check', 'route' => 'stores.closing', 'permission' => 'stores.close', 'active' => 'stores.closing'],
            ['label' => 'Monthly Value Closing', 'icon' => 'fa-solid fa-coins', 'route' => 'stores.value-closing', 'permission' => 'stores.close', 'active' => 'stores.value-closing'],
        ],
    ],
    [
        'title' => 'Reports',
        'items' => [
            ['label' => 'Stores Reports', 'icon' => 'fa-solid fa-chart-column', 'route' => 'stores.reports', 'permission' => 'stores.view', 'active' => 'stores.reports'],
        ],
    ],
];

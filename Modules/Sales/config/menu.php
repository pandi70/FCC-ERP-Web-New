<?php

// Menu structure from CR Rev 4.4 (Contract Review - Order Entry UI diagram).
return [
    [
        'title' => 'Pre-Order',
        'items' => [
            ['label' => 'Overview', 'icon' => 'fa-solid fa-gauge', 'route' => 'sales.index', 'permission' => 'sales.access', 'active' => 'sales.index'],
            ['label' => 'Quote Customer', 'icon' => 'fa-solid fa-address-card', 'route' => 'sales.quote-customers.index', 'permission' => 'sales.quote-customers.view'],
            ['label' => 'Quote Register', 'icon' => 'fa-solid fa-file-invoice', 'route' => 'sales.quotes.index', 'permission' => 'sales.quotes.view'],
            // Customer master lives in Core; listed here so it sits with the pre-order screens.
            ['label' => 'Customers', 'icon' => 'fa-solid fa-building', 'route' => 'core.customers.index', 'permission' => 'core.customers.view'],
        ],
    ],
    [
        'title' => 'Project Management',
        'items' => [
            ['label' => 'Work Orders', 'icon' => 'fa-solid fa-clipboard-list', 'route' => 'sales.work-orders.index', 'permission' => 'sales.work-orders.view'],
            ['label' => 'Order Acknowledgement', 'icon' => 'fa-solid fa-file-signature', 'route' => 'sales.oa.index', 'permission' => 'sales.oa.view'],
            ['label' => 'Contract Review', 'icon' => 'fa-solid fa-file-contract', 'route' => 'sales.croe.index', 'permission' => 'sales.croe.view', 'active' => ['sales.croe.index', 'sales.croe.show']],
            ['label' => 'CR Approval', 'icon' => 'fa-solid fa-stamp', 'route' => 'sales.croe.approvals', 'permission' => 'sales.croe.approve', 'active' => 'sales.croe.approvals'],
        ],
    ],
];

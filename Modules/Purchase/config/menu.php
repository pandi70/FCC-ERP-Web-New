<?php

// Purchase, grouped like the desktop menus: Purchasing Information, Purchasing Control, Expediting, Masters.
return [
    [
        'title' => 'Purchasing Information',
        'items' => [
            ['label' => 'Purchase Orders', 'icon' => 'fa-solid fa-file-invoice-dollar', 'route' => 'purchase.orders.index', 'permission' => 'purchase.orders.view', 'active' => ['purchase.orders.*']],
            ['label' => 'Sub-contract Order Placement', 'icon' => 'fa-solid fa-truck-arrow-right', 'route' => 'purchase.subcontract', 'permission' => 'purchase.orders.view', 'active' => 'purchase.subcontract'],
            ['label' => 'RFQ', 'icon' => 'fa-solid fa-envelope-open-text', 'route' => 'purchase.rfqs', 'permission' => 'purchase.orders.view', 'active' => ['purchase.rfqs*']],
            ['label' => 'Advance Payment', 'icon' => 'fa-solid fa-money-bill-transfer', 'route' => 'purchase.advance-payments', 'permission' => 'purchase.orders.view', 'active' => 'purchase.advance-payments'],
        ],
    ],
    [
        'title' => 'Purchasing Control',
        'items' => [
            ['label' => 'PO Approval', 'icon' => 'fa-solid fa-stamp', 'route' => 'purchase.approvals', 'permission' => 'purchase.orders.approve', 'active' => 'purchase.approvals'],
            ['label' => 'Supplier Evaluation', 'icon' => 'fa-solid fa-clipboard-check', 'route' => 'purchase.evaluations', 'permission' => 'purchase.suppliers.view', 'active' => 'purchase.evaluations'],
            ['label' => 'MOQ | EOQ | ROL', 'icon' => 'fa-solid fa-hourglass-half', 'route' => 'purchase.lead-times', 'permission' => 'purchase.suppliers.view', 'active' => 'purchase.lead-times'],
        ],
    ],
    [
        'title' => 'Expediting',
        'items' => [
            ['label' => 'Supplier OA & Delivery Date', 'icon' => 'fa-solid fa-truck-fast', 'route' => 'purchase.expediting', 'permission' => 'purchase.orders.view', 'active' => 'purchase.expediting'],
            ['label' => 'Failure Analysis', 'icon' => 'fa-solid fa-triangle-exclamation', 'route' => 'purchase.failure-analysis', 'permission' => 'purchase.orders.view', 'active' => 'purchase.failure-analysis'],
        ],
    ],
    [
        'title' => 'Reports',
        'items' => [
            ['label' => 'Purchase Reports', 'icon' => 'fa-solid fa-chart-column', 'route' => 'purchase.reports', 'permission' => 'purchase.orders.view', 'active' => 'purchase.reports'],
        ],
    ],
    [
        'title' => 'Purchase Masters',
        'items' => [
            ['label' => 'Suppliers', 'icon' => 'fa-solid fa-truck-field', 'route' => 'purchase.suppliers.index', 'permission' => 'purchase.suppliers.view', 'active' => ['purchase.suppliers.*']],
            ['label' => 'Supplier Price & Leadtime', 'icon' => 'fa-solid fa-tags', 'route' => 'purchase.prices.index', 'permission' => 'purchase.suppliers.view', 'active' => ['purchase.prices.*']],
            ['label' => 'Part Group Assignment', 'icon' => 'fa-solid fa-object-group', 'route' => 'purchase.part-groups', 'permission' => 'purchase.suppliers.view', 'active' => 'purchase.part-groups'],
            ['label' => 'Resource Part Mapping', 'icon' => 'fa-solid fa-diagram-project', 'route' => 'purchase.resource-maps', 'permission' => 'purchase.suppliers.view', 'active' => 'purchase.resource-maps'],
            ['label' => 'Masters Table', 'icon' => 'fa-solid fa-table-list', 'route' => 'purchase.masters', 'permission' => 'purchase.suppliers.view', 'active' => 'purchase.masters'],
        ],
    ],
];

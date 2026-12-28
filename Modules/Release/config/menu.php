<?php

// Product Release (desktop "10.Product Release" menu).
return [
    [
        'title' => 'Product Release',
        'items' => [
            ['label' => 'Shipment Lot', 'icon' => 'fa-solid fa-truck-ramp-box', 'route' => 'release.shipment-lot', 'permission' => 'release.view', 'active' => 'release.shipment-lot'],
            ['label' => 'Rescheduling MS-6C', 'icon' => 'fa-solid fa-calendar-days', 'route' => 'release.ms6c', 'permission' => 'release.view', 'active' => 'release.ms6c'],
            ['label' => 'FG to Ship Days', 'icon' => 'fa-solid fa-business-time', 'route' => 'release.ship-days', 'permission' => 'release.view', 'active' => 'release.ship-days'],
            ['label' => 'Product Release Reports', 'icon' => 'fa-solid fa-chart-column', 'route' => 'release.reports', 'permission' => 'release.view', 'active' => 'release.reports'],
        ],
    ],
];

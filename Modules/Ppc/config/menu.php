<?php

// PPC, grouped like the desktop menus.
return [
    [
        'title' => 'Production Control',
        'items' => [
            ['label' => 'Production Orders', 'icon' => 'fa-solid fa-clipboard-list', 'route' => 'ppc.orders', 'permission' => 'ppc.view', 'active' => 'ppc.orders'],
            ['label' => 'Paint Index', 'icon' => 'fa-solid fa-fill-drip', 'route' => 'ppc.paint-index', 'permission' => 'ppc.view', 'active' => 'ppc.paint-index'],
            ['label' => 'Design Validation Plan', 'icon' => 'fa-solid fa-vial-circle-check', 'route' => 'ppc.validation', 'permission' => 'ppc.view', 'active' => 'ppc.validation'],
            ['label' => 'Manufacturing Resource Plan', 'icon' => 'fa-solid fa-screwdriver-wrench', 'route' => 'ppc.resources', 'permission' => 'ppc.view', 'active' => 'ppc.resources'],
            ['label' => 'Rescheduling MS-5C', 'icon' => 'fa-solid fa-calendar-days', 'route' => 'ppc.rescheduling', 'permission' => 'ppc.view', 'active' => 'ppc.rescheduling'],
        ],
    ],
    [
        'title' => 'Masters',
        'items' => [
            ['label' => 'PPC Masters', 'icon' => 'fa-solid fa-table-list', 'route' => 'ppc.masters', 'permission' => 'ppc.view', 'active' => 'ppc.masters'],
            ['label' => 'Paint Instrument Details', 'icon' => 'fa-solid fa-gauge', 'route' => 'ppc.paint-instruments', 'permission' => 'ppc.view', 'active' => 'ppc.paint-instruments'],
        ],
    ],
    [
        'title' => 'Reports',
        'items' => [
            ['label' => 'PPC Reports', 'icon' => 'fa-solid fa-chart-column', 'route' => 'ppc.reports', 'permission' => 'ppc.view', 'active' => 'ppc.reports'],
        ],
    ],
];

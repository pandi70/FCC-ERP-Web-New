<?php

// Assembly, grouped like the desktop menus (Assembly, Quality, Stores, Plan).
return [
    [
        'title' => 'Assembly',
        'items' => [
            ['label' => 'Assembly Inspection Request', 'icon' => 'fa-solid fa-clipboard-question', 'route' => 'assembly.air', 'permission' => 'assembly.view', 'active' => 'assembly.air'],
            ['label' => 'Assembly Running Card', 'icon' => 'fa-solid fa-id-card', 'route' => 'assembly.running-card', 'permission' => 'assembly.view', 'active' => 'assembly.running-card'],
            ['label' => 'Assembly WIP', 'icon' => 'fa-solid fa-gears', 'route' => 'assembly.wip', 'permission' => 'assembly.view', 'active' => 'assembly.wip'],
            ['label' => 'Valve Test Certificate', 'icon' => 'fa-solid fa-certificate', 'route' => 'assembly.vtc', 'permission' => 'assembly.view', 'active' => 'assembly.vtc'],
            ['label' => 'Packing Box Ready', 'icon' => 'fa-solid fa-box', 'route' => 'assembly.packing-box', 'permission' => 'assembly.view', 'active' => 'assembly.packing-box'],
            ['label' => 'AAN (Quality)', 'icon' => 'fa-solid fa-clipboard-check', 'route' => 'assembly.aan-quality', 'permission' => 'assembly.view', 'active' => 'assembly.aan-quality'],
            ['label' => 'AAN (Stores)', 'icon' => 'fa-solid fa-warehouse', 'route' => 'assembly.aan-stores', 'permission' => 'assembly.view', 'active' => 'assembly.aan-stores'],
            ['label' => 'TPI Schedule', 'icon' => 'fa-solid fa-user-check', 'route' => 'assembly.tpi', 'permission' => 'assembly.view', 'active' => 'assembly.tpi'],
            ['label' => 'Assembly Reports', 'icon' => 'fa-solid fa-chart-column', 'route' => 'assembly.reports', 'permission' => 'assembly.view', 'active' => 'assembly.reports'],
        ],
    ],
];

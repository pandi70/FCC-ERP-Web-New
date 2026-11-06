<?php

return [
    [
        'title' => 'Production',
        'items' => [
            ['label' => 'Shop Order', 'icon' => 'fa-solid fa-gears', 'route' => 'machineshop.orders.index', 'permission' => 'machineshop.view', 'active' => ['machineshop.orders.*']],
            ['label' => 'Daily Production Log', 'icon' => 'fa-solid fa-clipboard-list', 'route' => 'machineshop.log', 'permission' => 'machineshop.view', 'active' => 'machineshop.log'],
            ['label' => 'Shop Receipt Note', 'icon' => 'fa-solid fa-truck-ramp-box', 'route' => 'machineshop.srns', 'permission' => 'machineshop.view', 'active' => 'machineshop.srns'],
        ],
    ],
    [
        'title' => 'Masters',
        'items' => [
            ['label' => 'Machines and Operations', 'icon' => 'fa-solid fa-gear', 'route' => 'machineshop.masters', 'permission' => 'machineshop.view', 'active' => 'machineshop.masters'],
            ['label' => 'WPS Masters', 'icon' => 'fa-solid fa-fire', 'route' => 'machineshop.wps', 'permission' => 'machineshop.view', 'active' => 'machineshop.wps'],
        ],
    ],
];

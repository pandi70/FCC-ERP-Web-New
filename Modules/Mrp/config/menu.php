<?php

return [
    [
        'title' => 'MRP',
        'items' => [
            ['label' => 'MRP Run', 'icon' => 'fa-solid fa-gears', 'route' => 'mrp.index', 'permission' => 'mrp.view', 'active' => 'mrp.index'],
            ['label' => 'Shortages', 'icon' => 'fa-solid fa-triangle-exclamation', 'route' => 'mrp.shortages', 'permission' => 'mrp.view', 'active' => 'mrp.shortages'],
            ['label' => 'Indents', 'icon' => 'fa-solid fa-cart-plus', 'route' => 'mrp.indents', 'permission' => 'mrp.view', 'active' => 'mrp.indents'],
        ],
    ],
];

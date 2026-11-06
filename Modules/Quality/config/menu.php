<?php

return [
    [
        'title' => 'Quality',
        'items' => [
            ['label' => 'DC Return QA', 'icon' => 'fa-solid fa-rotate-left', 'route' => 'quality.dc-returns', 'permission' => 'quality.view', 'active' => 'quality.dc-returns'],
            ['label' => 'Line Rejection', 'icon' => 'fa-solid fa-ban', 'route' => 'quality.line-rejections.index', 'permission' => 'quality.view', 'active' => ['quality.line-rejections.*']],
            ['label' => 'Goods Acceptance Note', 'icon' => 'fa-solid fa-clipboard-check', 'route' => 'quality.inspections.index', 'permission' => 'quality.view', 'active' => ['quality.inspections.*']],
            ['label' => 'Certificate of Conformity', 'icon' => 'fa-solid fa-certificate', 'route' => 'quality.cocs', 'permission' => 'quality.view', 'active' => 'quality.cocs'],
            ['label' => 'Quality Reports', 'icon' => 'fa-solid fa-chart-column', 'route' => 'quality.reports', 'permission' => 'quality.view', 'active' => 'quality.reports'],
        ],
    ],
];

<?php

// Bill of Materials, desktop menu "Masters".
return [
    [
        'title' => 'Bill of Materials',
        'items' => [
            ['label' => 'Part Codes', 'icon' => 'fa-solid fa-puzzle-piece', 'route' => 'bom.part-codes', 'permission' => 'bom.masters.view', 'active' => 'bom.part-codes'],
            ['label' => 'Material Codes', 'icon' => 'fa-solid fa-flask', 'route' => 'bom.material-codes', 'permission' => 'bom.masters.view', 'active' => 'bom.material-codes'],
            ['label' => 'Batch Codes', 'icon' => 'fa-solid fa-layer-group', 'route' => 'bom.batch-codes', 'permission' => 'bom.masters.view', 'active' => 'bom.batch-codes'],
            ['label' => 'Part Numbers', 'icon' => 'fa-solid fa-barcode', 'route' => 'bom.part-numbers', 'permission' => 'bom.masters.view', 'active' => 'bom.part-numbers'],
            ['label' => 'Resource Part Numbers', 'icon' => 'fa-solid fa-toolbox', 'route' => 'bom.resource-codes', 'permission' => 'bom.masters.view', 'active' => 'bom.resource-codes'],
            ['label' => 'Customer Part Numbers', 'icon' => 'fa-solid fa-handshake', 'route' => 'bom.customer-codes', 'permission' => 'bom.masters.view', 'active' => 'bom.customer-codes'],
            ['label' => 'Trees', 'icon' => 'fa-solid fa-sitemap', 'route' => 'bom.trees', 'permission' => 'bom.masters.view', 'active' => 'bom.trees'],
            ['label' => 'Clusters', 'icon' => 'fa-solid fa-cubes', 'route' => 'bom.clusters', 'permission' => 'bom.masters.view', 'active' => 'bom.clusters'],
            ['label' => 'Reference Lists', 'icon' => 'fa-solid fa-list-ul', 'route' => 'bom.reference', 'permission' => 'bom.masters.view', 'active' => 'bom.reference'],
            ['label' => 'Approvals', 'icon' => 'fa-solid fa-stamp', 'route' => 'bom.approvals', 'permission' => 'bom.masters.approve', 'active' => 'bom.approvals'],
        ],
    ],
];

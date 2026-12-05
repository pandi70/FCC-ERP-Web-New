<?php

// Bill of Materials, desktop menu "Masters".
return [
    [
        'title' => 'Bill of Materials',
        'items' => [
            ['label' => 'Assembly BOM', 'icon' => 'fa-solid fa-diagram-project', 'route' => 'bom.assembly.index', 'permission' => 'bom.assembly.view', 'active' => ['bom.assembly.*']],
            ['label' => 'Engineering Changes', 'icon' => 'fa-solid fa-code-compare', 'route' => 'bom.ecos.index', 'permission' => 'bom.eco.view', 'active' => ['bom.ecos.*']],
            ['label' => 'Deviation Authorization', 'icon' => 'fa-solid fa-triangle-exclamation', 'route' => 'bom.dars', 'permission' => 'bom.eco.view', 'active' => 'bom.dars'],
            ['label' => 'Standard Tables', 'icon' => 'fa-solid fa-table-cells', 'route' => 'bom.std.tables', 'permission' => 'bom.std.view', 'active' => 'bom.std.tables'],
            ['label' => 'Trim Material Designation', 'icon' => 'fa-solid fa-gears', 'route' => 'bom.std.trims', 'permission' => 'bom.std.view', 'active' => 'bom.std.trims'],
            ['label' => 'Standard Cost Book', 'icon' => 'fa-solid fa-indian-rupee-sign', 'route' => 'bom.std.costs', 'permission' => 'bom.cost.view', 'active' => 'bom.std.costs'],
            ['label' => 'BOM Reports', 'icon' => 'fa-solid fa-chart-column', 'route' => 'bom.reports', 'permission' => 'bom.assembly.view', 'active' => 'bom.reports'],
            ['label' => 'Spec Amendment Hold', 'icon' => 'fa-solid fa-file-pen', 'route' => 'bom.spec-amendments', 'permission' => 'bom.assembly.view', 'active' => 'bom.spec-amendments'],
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

<?php

/*
| Home page: the desktop ERP launcher (columns -> sections -> items).
|
| Only what is built in the web ERP and allowed for the user is shown: an item needs a
| 'route' (and its 'permission'); a section is shown when it or one of its items is
| available. Entries without a route are the desktop screens still to be moved; they
| stay listed here so they appear as soon as their route is added.
|
| Section extras for the home card: icon, color (accent), description, stat (a count
| from DashboardController::stats()).
*/
return [
    [
        'title' => 'Order Management',
        'sections' => [
            ['title' => 'Contract Review', 'route' => 'sales.index', 'permission' => 'sales.access',
                'icon' => 'fa-solid fa-file-contract', 'color' => '#2563eb', 'stat' => 'open_work_orders',
                'description' => 'Order acknowledgement, contract review and approval of work orders.',
                'items' => [
                    ['label' => 'Order Entry', 'route' => 'sales.oa.index', 'permission' => 'sales.oa.view'],
                    ['label' => 'Contract Review', 'route' => 'sales.croe.index', 'permission' => 'sales.croe.view'],
                    ['label' => 'CR Approval', 'route' => 'sales.croe.approvals', 'permission' => 'sales.croe.approve'],
                ]],
            ['title' => 'Engineering', 'icon' => 'fa-solid fa-gears', 'color' => '#0891b2', 'items' => [
                ['label' => 'Engineering review'], ['label' => 'BOM'], ['label' => 'NPD Planning'], ['label' => 'ECO'],
            ]],
            ['title' => 'Planning & Scheduling', 'route' => 'planning.schedules.index', 'permission' => 'planning.schedule.view',
                'icon' => 'fa-solid fa-calendar-days', 'color' => '#059669', 'stat' => 'waiting_planning',
                'description' => 'Milestone planning from order receipt to shipment, released for manufacturing.',
                'items' => [
                    ['label' => 'Mile stone planning', 'route' => 'planning.schedules.index', 'permission' => 'planning.schedule.view'],
                    ['label' => 'Order progress heat map'],
                ]],
            ['title' => 'Design', 'route' => 'bom.part-codes', 'permission' => 'bom.masters.view',
                'icon' => 'fa-solid fa-compass-drafting', 'color' => '#7c3aed', 'stat' => 'part_codes',
                'description' => 'Part code, material code and part number masters, trees and clusters.',
                'items' => [
                    ['label' => 'NPD Task status updates'],
                    ['label' => 'Documents Master'],
                    ['label' => 'Standard Tables'],
                    ['label' => 'PC, MC, PN creations & Maintenance', 'route' => 'bom.part-codes', 'permission' => 'bom.masters.view'],
                    ['label' => 'Resource Part Numbers', 'route' => 'bom.resource-codes', 'permission' => 'bom.masters.view'],
                    ['label' => 'Customer Part Numbers', 'route' => 'bom.customer-codes', 'permission' => 'bom.masters.view'],
                    ['label' => 'Tree, Cluster Creation & Maintenance', 'route' => 'bom.trees', 'permission' => 'bom.masters.view'],
                    ['label' => 'Approvals', 'route' => 'bom.approvals', 'permission' => 'bom.masters.approve'],
                ]],
        ],
    ],
    [
        'title' => 'Materials Management',
        'sections' => [
            ['title' => 'Purchasing', 'route' => 'purchase.orders.index', 'permission' => 'purchase.orders.view',
                'icon' => 'fa-solid fa-file-invoice-dollar', 'color' => '#0d9488', 'stat' => 'po_awaiting_approval',
                'description' => 'Suppliers, supplier prices and lead times, purchase orders and their approval.',
                'items' => [
                    ['label' => 'Supplier Master', 'route' => 'purchase.suppliers.index', 'permission' => 'purchase.suppliers.view'],
                    ['label' => 'Supplier Price & Leadtime', 'route' => 'purchase.prices.index', 'permission' => 'purchase.suppliers.view'],
                    ['label' => 'Vendor Part Assignment'],
                    ['label' => 'Supplier Order Placement', 'route' => 'purchase.orders.index', 'permission' => 'purchase.orders.view'],
                    ['label' => 'PO Approval', 'route' => 'purchase.approvals', 'permission' => 'purchase.orders.approve'],
                    ['label' => 'Sub-contract Order Placement'], ['label' => 'Sample development order'], ['label' => 'Bill passing & Cost Control'],
                    ['label' => 'Supplier NC'], ['label' => 'Supplier Quality'],
                ]],
            ['title' => 'Kitting', 'items' => [['label' => 'Shortage Reports & Expediting'], ['label' => 'Stock Closing, Stock Verification']]],
        ],
    ],
    [
        'title' => 'PPC',
        'sections' => [
            ['title' => 'Production Planning', 'items' => [
                ['label' => 'Master Production Plan'], ['label' => 'Assembly Order'], ['label' => 'Assembly Running Card'], ['label' => 'Product Release Request'],
            ]],
            ['title' => 'Product Release', 'items' => [['label' => 'Valve Test Certification'], ['label' => 'Packing Slip'], ['label' => 'Invoice & Packing List']]],
        ],
    ],
    [
        'title' => 'Others',
        'sections' => [
            ['title' => 'Administration', 'icon' => 'fa-solid fa-user-shield', 'color' => '#475569', 'stat' => 'active_users',
                'description' => 'Users, roles and the lists used in every dropdown.',
                'items' => [
                    ['label' => 'General Information', 'route' => 'core.lookups.index', 'permission' => 'core.lookups.manage'],
                    ['label' => 'Non Conformance Report'],
                    ['label' => 'User Management', 'route' => 'core.users.index', 'permission' => 'core.users.manage'],
                    ['label' => 'Roles & Rights', 'route' => 'core.roles.index', 'permission' => 'core.roles.manage'],
                    ['label' => 'ERP Reports'], ['label' => 'Exclusions from ERP'], ['label' => 'Customer Complaints'], ['label' => 'GAD Automation'],
                ]],
            ['title' => 'MRP Pigging', 'items' => [['label' => 'Indent verification'], ['label' => 'Stock accuracy report'], ['label' => 'Change Part Number']]],
        ],
    ],
    [
        'title' => 'Dash Board & MIS Reports',
        'sections' => [
            ['title' => 'Sales', 'route' => 'sales.quotes.index', 'permission' => 'sales.quotes.view',
                'icon' => 'fa-solid fa-chart-line', 'color' => '#d97706', 'stat' => 'open_quotes',
                'description' => 'Quote register and order booking across customers.',
                'items' => [
                    ['label' => 'Order booking', 'route' => 'sales.work-orders.index', 'permission' => 'sales.work-orders.view'],
                    ['label' => 'Quote basket', 'route' => 'sales.quotes.index', 'permission' => 'sales.quotes.view'],
                    ['label' => 'Customers', 'route' => 'core.customers.index', 'permission' => 'core.customers.view'],
                ]],
            ['title' => 'Operations', 'items' => [['label' => 'Weekly Shipment Plan'], ['label' => 'OTD'], ['label' => 'Inventory days']]],
            ['title' => 'Finance', 'items' => [
                ['label' => 'A/C Receivables'], ['label' => 'A/C Payables'], ['label' => 'Fixed expenditure'], ['label' => 'PBT'], ['label' => 'Cash Flow Forecast'],
            ]],
        ],
    ],
];

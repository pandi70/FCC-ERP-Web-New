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
            ['title' => 'Sales', 'route' => 'sales.quotes.index', 'permission' => 'sales.quotes.view',
                'icon' => 'fa-solid fa-chart-line', 'color' => '#d97706', 'stat' => 'open_quotes',
                'description' => 'Quotes, order booking and customers.',
                'items' => [
                    ['label' => 'Order booking', 'route' => 'sales.work-orders.index', 'permission' => 'sales.work-orders.view'],
                    ['label' => 'Quote basket', 'route' => 'sales.quotes.index', 'permission' => 'sales.quotes.view'],
                    ['label' => 'Customers', 'route' => 'core.customers.index', 'permission' => 'core.customers.view'],
                ]],
            ['title' => 'Contract Review', 'route' => 'sales.index', 'permission' => 'sales.access',
                'icon' => 'fa-solid fa-file-contract', 'color' => '#2563eb', 'stat' => 'open_work_orders',
                'description' => 'Order entry, review and approval.',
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
                'description' => 'Milestones from order to shipment.',
                'items' => [
                    ['label' => 'Mile stone planning', 'route' => 'planning.schedules.index', 'permission' => 'planning.schedule.view'],
                    ['label' => 'Order progress heat map'],
                ]],
            ['title' => 'Design', 'route' => 'bom.part-codes', 'permission' => 'bom.masters.view',
                'icon' => 'fa-solid fa-compass-drafting', 'color' => '#7c3aed', 'stat' => 'part_codes',
                'description' => 'Part masters, trees and clusters.',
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
        'title' => 'PPC',
        'sections' => [
            ['title' => 'PPC', 'route' => 'ppc.orders', 'permission' => 'ppc.view', 'icon' => 'fa-solid fa-industry', 'color' => '#c2410c', 'stat' => 'ppc_orders',
                'description' => 'Production orders, paint index and MS-5C.', 'items' => [
                    ['label' => 'Master Production Plan'], ['label' => 'Assembly Order', 'route' => 'ppc.orders', 'permission' => 'ppc.view'], ['label' => 'Paint Index', 'route' => 'ppc.paint-index', 'permission' => 'ppc.view'], ['label' => 'Design Validation Plan', 'route' => 'ppc.validation', 'permission' => 'ppc.view'], ['label' => 'PPC Reports', 'route' => 'ppc.reports', 'permission' => 'ppc.view'], ['label' => 'Assembly Running Card', 'route' => 'assembly.running-card', 'permission' => 'assembly.view'], ['label' => 'Product Release Request'],
                ]],
            ['title' => 'Assembly', 'route' => 'assembly.air', 'permission' => 'assembly.view', 'icon' => 'fa-solid fa-screwdriver-wrench', 'color' => '#0891b2', 'stat' => 'aans_awaiting_qa',
                'description' => 'Inspection requests, running card, WIP and AAN.', 'items' => [
                    ['label' => 'Assembly Inspection Request', 'route' => 'assembly.air', 'permission' => 'assembly.view'],
                    ['label' => 'Assembly Running Card', 'route' => 'assembly.running-card', 'permission' => 'assembly.view'],
                    ['label' => 'Assembly WIP', 'route' => 'assembly.wip', 'permission' => 'assembly.view'],
                    ['label' => 'AAN (Quality)', 'route' => 'assembly.aan-quality', 'permission' => 'assembly.view'],
                    ['label' => 'AAN (Stores)', 'route' => 'assembly.aan-stores', 'permission' => 'assembly.view'],
                    ['label' => 'TPI Schedule', 'route' => 'assembly.tpi', 'permission' => 'assembly.view'],
                    ['label' => 'Packing Box Ready', 'route' => 'assembly.packing-box', 'permission' => 'assembly.view'],
                    ['label' => 'Assembly Reports', 'route' => 'assembly.reports', 'permission' => 'assembly.view'],
                ]],
            ['title' => 'Product Release', 'route' => 'release.shipment-lot', 'permission' => 'release.view', 'icon' => 'fa-solid fa-truck-fast', 'color' => '#be185d', 'stat' => 'serials_without_lot',
                'description' => 'Test certificates, shipment lots and MS-6C.', 'items' => [
                    ['label' => 'Valve Test Certification', 'route' => 'assembly.vtc', 'permission' => 'assembly.view'],
                    ['label' => 'Shipment Lot', 'route' => 'release.shipment-lot', 'permission' => 'release.view'],
                    ['label' => 'Rescheduling MS-6C', 'route' => 'release.ms6c', 'permission' => 'release.view'],
                    ['label' => 'Product Release Reports', 'route' => 'release.reports', 'permission' => 'release.view'],
                    ['label' => 'FG to Ship Days', 'route' => 'release.ship-days', 'permission' => 'release.view'],
                    ['label' => 'Packing Slip'], ['label' => 'Invoice & Packing List'],
                ]],
        ],
    ],
    [
        'title' => 'Materials Management',
        'sections' => [
            ['title' => 'Purchasing', 'route' => 'purchase.orders.index', 'permission' => 'purchase.orders.view',
                'icon' => 'fa-solid fa-file-invoice-dollar', 'color' => '#0d9488', 'stat' => 'po_awaiting_approval',
                'description' => 'Suppliers, prices and purchase orders.',
                'items' => [
                    ['label' => 'Supplier Master', 'route' => 'purchase.suppliers.index', 'permission' => 'purchase.suppliers.view'],
                    ['label' => 'Supplier Price & Leadtime', 'route' => 'purchase.prices.index', 'permission' => 'purchase.suppliers.view'],
                    ['label' => 'Vendor Part Assignment'],
                    ['label' => 'Supplier Order Placement', 'route' => 'purchase.orders.index', 'permission' => 'purchase.orders.view'],
                    ['label' => 'PO Approval', 'route' => 'purchase.approvals', 'permission' => 'purchase.orders.approve'],
                    ['label' => 'Sub-contract Order Placement', 'route' => 'purchase.subcontract', 'permission' => 'purchase.orders.view'], ['label' => 'Sample development order'], ['label' => 'Bill passing & Cost Control'],
                    ['label' => 'Supplier NC'], ['label' => 'Supplier Quality'],
                ]],
            ['title' => 'Stores', 'route' => 'stores.grns.index', 'permission' => 'stores.view',
                'icon' => 'fa-solid fa-warehouse', 'color' => '#b45309', 'stat' => 'stock_parts',
                'description' => 'Goods in and out, stock and month end.',
                'items' => [
                    ['label' => 'Goods Receipt Note', 'route' => 'stores.grns.index', 'permission' => 'stores.view'],
                    ['label' => 'Assembly Order', 'route' => 'stores.assembly-orders', 'permission' => 'stores.view'],
                    ['label' => 'Issue Slip', 'route' => 'stores.issues', 'permission' => 'stores.view'],
                    ['label' => 'Return Note', 'route' => 'stores.returns', 'permission' => 'stores.view'],
                    ['label' => 'Delivery Challan', 'route' => 'stores.dcs.index', 'permission' => 'stores.view'],
                    ['label' => 'View Stock', 'route' => 'stores.stock', 'permission' => 'stores.view'],
                    ['label' => 'Product Ledger', 'route' => 'stores.ledger', 'permission' => 'stores.view'],
                    ['label' => 'FG to Components', 'route' => 'stores.fg', 'permission' => 'stores.view'],
                    ['label' => 'Inventory Accuracy', 'route' => 'stores.accuracy', 'permission' => 'stores.view'],
                    ['label' => 'Change Part Number', 'route' => 'stores.part-changes', 'permission' => 'stores.view'],
                    ['label' => 'Internal Unit Transfer', 'route' => 'stores.unit-transfers', 'permission' => 'stores.view'],
                    ['label' => 'End Bits', 'route' => 'stores.end-bits', 'permission' => 'stores.view'],
                    ['label' => 'Store Stock Closing', 'route' => 'stores.closing', 'permission' => 'stores.close'],
                ]],
            ['title' => 'Quality', 'route' => 'quality.inspections.index', 'permission' => 'quality.view',
                'icon' => 'fa-solid fa-clipboard-check', 'color' => '#7c3aed', 'stat' => 'grns_awaiting_qa',
                'description' => 'GAN, line rejection, COC and reports.',
                'items' => [
                    ['label' => 'Goods Acceptance Note', 'route' => 'quality.inspections.index', 'permission' => 'quality.view'],
                    ['label' => 'Line Rejection', 'route' => 'quality.line-rejections.index', 'permission' => 'quality.view'],
                    ['label' => 'DC Return QA', 'route' => 'quality.dc-returns', 'permission' => 'quality.view'],
                ]],
            ['title' => 'Machine Shop', 'route' => 'machineshop.orders.index', 'permission' => 'machineshop.view',
                'icon' => 'fa-solid fa-gears', 'color' => '#0f766e', 'stat' => 'open_shop_orders',
                'description' => 'Shop orders, daily log and SRN.',
                'items' => [
                    ['label' => 'Shop Order', 'route' => 'machineshop.orders.index', 'permission' => 'machineshop.view'],
                    ['label' => 'Daily Production Log', 'route' => 'machineshop.log', 'permission' => 'machineshop.view'],
                    ['label' => 'Shop Receipt Note', 'route' => 'machineshop.srns', 'permission' => 'machineshop.view'],
                    ['label' => 'Machines and Operations', 'route' => 'machineshop.masters', 'permission' => 'machineshop.view'],
                    ['label' => 'WPS Masters', 'route' => 'machineshop.wps', 'permission' => 'machineshop.view'],
                ]],
            ['title' => 'MRP', 'route' => 'mrp.index', 'permission' => 'mrp.view',
                'icon' => 'fa-solid fa-diagram-project', 'color' => '#be123c', 'stat' => 'mrp_indents',
                'description' => 'Shortages and what Purchase must buy.',
                'items' => [
                    ['label' => 'MRP Run', 'route' => 'mrp.index', 'permission' => 'mrp.view'],
                    ['label' => 'Shortages', 'route' => 'mrp.shortages', 'permission' => 'mrp.view'],
                    ['label' => 'Indents', 'route' => 'mrp.indents', 'permission' => 'mrp.view'],
                ]],
            ['title' => 'Kitting', 'items' => [['label' => 'Shortage Reports & Expediting'], ['label' => 'Stock Closing, Stock Verification']]],
        ],
    ],
    [
        'title' => 'Others',
        'sections' => [
            ['title' => 'Administration', 'icon' => 'fa-solid fa-user-shield', 'color' => '#475569', 'stat' => 'active_users',
                'description' => 'Users, roles and dropdown lists.',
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
            ['title' => 'Operations', 'items' => [['label' => 'Weekly Shipment Plan'], ['label' => 'OTD'], ['label' => 'Inventory days']]],
            ['title' => 'Finance', 'items' => [
                ['label' => 'A/C Receivables'], ['label' => 'A/C Payables'], ['label' => 'Fixed expenditure'], ['label' => 'PBT'], ['label' => 'Cash Flow Forecast'],
            ]],
        ],
    ],
];

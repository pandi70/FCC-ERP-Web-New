<?php

/*
| Engineering changes: the old SVMASTER lists (BOM_Auto_ECOType, DocType, ECORejectionreason, Changecategory, Dispositionaction).
*/
return [
    // B (GAD) was "under development" in the desktop and C (tree and cluster) never held a row
    'types' => ['A' => 'Purchasing Info'],

    // Document types an ECO can be raised for, and which codes its approval lists (pc: part codes, mc: material codes, bc: batch codes)
    'doc_types' => [
        1 => ['Procedures', null], 2 => ['Part drawings', 'pc'], 3 => ['PTS', 'mc'], 4 => ['FMS', null], 5 => ['FAP', null], 6 => ['PSR', 'bc'],
        7 => ['Special Process', null], 8 => ['Design Planning Manual', null], 9 => ['Design manual', null], 10 => ['Engineering Manual', null],
        11 => ['Materials Manual', null], 12 => ['PSP', 'bc'],
    ],

    'rejection_reasons' => [1 => 'Affects interchangeability', 2 => 'Non standard practice / Requirement', 3 => 'Not Feasible', 4 => 'Not Required'],

    'change_categories' => [
        1 => 'Design Improvement / Standardisation', 2 => 'Manufacturing Feasibility', 3 => 'Assembly / Handling Feasibility',
        4 => 'Design / Drawing Error', 5 => 'Customer / Supplier initiated Changes',
    ],

    // Stock already in the pipeline, and what may be done with it at each stage (desktop Dispositionaction flags)
    'stages' => ['uo' => 'Under order', 'ui' => 'Under inspection', 'stock' => 'In stock', 'wip' => 'WIP', 'fg' => 'FG'],
    'actions' => [
        1 => ['Rework', ['uo', 'ui', 'stock', 'wip', 'fg']],
        2 => ['Scrap', ['uo', 'ui', 'stock', 'wip', 'fg']],
        3 => ['Use as is', ['uo', 'ui', 'stock', 'wip', 'fg']],
        4 => ['Cancel Order', ['uo']],
        5 => ['None', ['uo']],
    ],
];

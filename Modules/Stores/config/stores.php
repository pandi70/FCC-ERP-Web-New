<?php

return [
    // GRNMaster.GRNStatus
    'grn_statuses' => [0 => 'Awaiting QA', 1 => 'QA completed', 2 => 'Bill passed', 3 => 'With purchase'],

    // PO types whose accepted goods go into stock (desktop AddPartNumToStk); merchant and miscellaneous are not stocked
    'stocked_po_types' => [0, 2, 3, 4, 5, 9, 10],
    // ... and those also counted as imported stock
    'import_po_types' => [3, 5, 10],
    // Sub-contract: only rework goes back to the PO balance
    'subcontract_po_types' => [2, 5],
    // Miscellaneous: no casting number, no QC status
    'misc_po_types' => [1, 8],

    // Receipts with no price of their own: their value is entered before the value closing (desktop applicable unit value)
    'applicable_value_types' => ['adjust', 'part_change', 'srn', 'fg_to_component'],

    // Stock movement types, for the Product Ledger
    'movement_types' => [
        'opening' => 'Opening balance', 'grn' => 'Goods accepted (GAN)', 'gan_reversal' => 'GAN correction',
        'issue' => 'Issue slip', 'return' => 'Return note', 'dc_out' => 'Delivery challan', 'dc_in' => 'DC return',
        'adjust' => 'Inventory accuracy', 'part_change' => 'Change part number', 'end_bit' => 'End bits', 'transfer' => 'Unit transfer', 'line_rejection' => 'Line rejection', 'shop_issue' => 'Shop order issue', 'srn' => 'Shop receipt note', 'fg_to_component' => 'FG to components',
    ],
];

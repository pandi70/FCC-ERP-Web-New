<?php

/*
| Purchase rules from the desktop "06.Purchase" (UIL/Purchase Order.cs, Poapproval.cs,
| SupplierMaster.cs).
*/
return [
    // PO types (PoTypeT): code => [label, letter at the end of the PO number, currency rule]
    // Desktop Fillnopccombo: Supplier A, Sub-Contractor B, Import C, Merchant-Domestic D,
    // CSP-Domestic E, CSP-Import F, Merchant / Miscellaneous-Import G.
    'po_types' => [
        0 => ['Supplier', 'A', 'domestic'],
        2 => ['Sub-Contractor', 'B', 'domestic'],
        3 => ['Import', 'C', 'import'],
        6 => ['Merchant - Domestic', 'D', 'domestic'],
        7 => ['Merchant - Import', 'G', 'import'],
        8 => ['Miscellaneous - Import', 'G', 'import'],
        9 => ['CSP - Domestic', 'E', 'domestic'],
        10 => ['CSP - Import', 'F', 'import'],
    ],

    // "PO For" on the PO screen
    'po_for' => ['components' => 'Components', 'resources' => 'Resources'],

    // "More than 26 Lineitem Selected"
    'max_lines' => 26,

    // "PO Value is Greater than 5 Lakhs Do you wish to Continue ?" on approval (INR)
    'approval_confirm_above' => 500000,

    'supplier_classes' => ['general' => 'General', 'critical' => 'Critical', 'non_critical' => 'Non critical'],
    'supplier_statuses' => ['active' => 'Active', 'holiday' => 'Holiday list', 'blocked' => 'Block list'],

    // Default ship-to address on a new PO (desktop "Change Ship to Address" defaults)
    'ship_to' => [
        'company' => 'Flow Control Commune Private Limited',
        'address1' => 'F-96 & 97, SIPCOT Industrial Park, 9th Main Road,',
        'address2' => 'Irungattukottai, Sriperumbudur',
        'city' => 'Chennai', 'state' => 'Tamil Nadu', 'pincode' => '602117', 'country' => 'India',
    ],
];

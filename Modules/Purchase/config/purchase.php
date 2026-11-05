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
        1 => ['Miscellaneous', null, 'domestic'],
        4 => ['Sub-Contractor Quarantine', null, 'domestic'],
        5 => ['Sub-Contractor Import', null, 'import'],
        2 => ['Sub-Contractor', 'B', 'domestic'],
        3 => ['Import', 'C', 'import'],
        6 => ['Merchant - Domestic', 'D', 'domestic'],
        7 => ['Merchant - Import', 'G', 'import'],
        8 => ['Miscellaneous - Import', 'G', 'import'],
        9 => ['CSP - Domestic', 'E', 'domestic'],
        10 => ['CSP - Import', 'F', 'import'],
    ],

    // "PO For" on the PO screen
    // Dropdown lists on the PO commercial terms (desktop SVMASTER masters)
    'tax_rates' => [                                  // TaxMaster: CGST_Service / SGST_Sale / IGST_ED rows, TCS
        'cgst' => [0, 0.05, 2.5, 6, 9, 14], 'sgst' => [0, 0.05, 2.5, 6, 9, 14], 'igst' => [0, 5, 12, 18, 28], 'tcs' => [0, 1],
    ],
    'freight_forwarders' => ['Any reputed', 'See Notes', 'Not Applicable'],   // MiscExpen "Frieght Forwarder", Enabled_PO
    'po_form_no' => 'FR/PU/001 Iss.02',               // form number printed at the foot of each PO page
    'po_acceptance_days' => 7,
    'test_certificates' => ['Required along with Material', 'Not Applicable'], // PO_Testcertificate
    'modes_of_transport' => ['By road', 'By air', 'By sea', 'By courier', 'By hand', 'Not Applicable'], // no desktop list

    // PO for (desktop Pur_POoptions used for part purchasing): decides which part numbers the PO may carry.
    // csp: customer part codes the customer supplies; resources: resource (R) part codes; the others: product/customer codes not customer-supplied.
    'po_for' => ['csp' => 'Customer Supplier Parts', 'shoporder' => 'Shoporder', 'components' => 'Components', 'resources' => 'Resource'],
    'po_for_codes' => [8 => 'csp', 11 => 'shoporder', 13 => 'components', 15 => 'resources'], // old POMaster.POoptioncode

    // "More than 26 Lineitem Selected"
    'max_lines' => 26,

    // "PO Value is Greater than 5 Lakhs Do you wish to Continue ?" on approval (INR)
    'approval_confirm_above' => 500000,

    'supplier_classes' => ['general' => 'General', 'critical' => 'Critical', 'non_critical' => 'Non critical'],
    'supplier_statuses' => ['active' => 'Active', 'holiday' => 'Holiday list', 'blocked' => 'Block list'],

    // Default ship-to address on a new PO (desktop "Change Ship to Address" defaults)
    'ship_to' => [
        'company' => 'FLOW CONTROL COMMUNE PRIVATE LIMITED',
        'address1' => 'Plot No. K22 & K23, South Avenue Road,',
        'address2' => 'SIPCOT Industrial park, Irungattukottai',
        'city' => 'Chennai', 'state' => 'Tamilnadu', 'pincode' => '602117', 'country' => 'India',
    ],
];

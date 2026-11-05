<?php

return [

    /*
    | Plant units. The keys match the desktop ERP's unitlocno values, so data
    | imported from the old system keeps its unit numbers.
    */
    'units' => [
        1 => env('FCC_UNIT_1_NAME', 'Unit 1'),
        2 => env('FCC_UNIT_2_NAME', 'Unit 2'),
    ],

    /*
    | Role that is allowed everything (checked in AppServiceProvider).
    */
    'admin_role' => 'Administrator',

    /*
    | Company letterhead on printed documents (PO, RFQ, ...).
    */
    // Browser used to turn printable pages into PDF downloads (Edge/Chrome); empty = look in the usual install paths.
    'pdf_browser' => env('PDF_BROWSER'),

    'company' => [
        'name' => 'Flow Control Commune Private Ltd.',
        'address' => ['Plot No. K22 & K23, Sipcot Industrial Park, Irungattukottai ,', 'Chennai-602117 , Tamilnadu , INDIA'],
        'phone' => '044 67130000',
        'cin' => 'U28999TN2022PTC149724',
        'gst' => '33AAECF9162D1ZT',
    ],

];

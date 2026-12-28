<?php

// Assembly settings (desktop Airaanfrml, TPISchedule).
return [
    // Assembly order types that put the part into stock at the Stores AAN (sub-assembly, spare, special purpose: ISSType 3, 4, 6).
    'stock_types' => [3, 4, 6],

    // Function checks ticked at the initial and final inspection (QCichk, Salesichk, Assyichk, Enggichk).
    'checks' => ['qc' => 'QC', 'sales' => 'Sales', 'assembly' => 'Assembly', 'engineering' => 'Engineering'],

    // TPI schedule stages, in the desktop column order (vd, surface, doc, bg, bbnde, alt, ah, painting, packing, pmi, hydro, fe, fat, cryo).
    'tpi_stages' => [
        'vd' => 'Dimension', 'surface' => 'Surface', 'doc' => 'Documentation', 'bg' => 'Body gas', 'bbnde' => 'NDE', 'alt' => 'Act leak',
        'ah' => 'Assy hydro', 'painting' => 'Painting', 'packing' => 'Packing', 'pmi' => 'PMI', 'hydro' => 'Hydro', 'fe' => 'FE', 'fat' => 'FAT', 'cryo' => 'Cryo',
    ],
    'tpi_statuses' => ['Scheduled', 'Completed', 'Failed', 'Cancelled'],
    // Valve test certificate, additional inspection / testing (VTC_AdditionalTestingDoc)
    'vtc_checks' => ['nameplate' => 'Name plate marking', 'dimension' => 'Dimension', 'visual' => 'Visual inspection', 'weight' => 'Weight', 'paint' => 'Paint'],
    // Assembly WIP report: lead days from assembly receipt (desktop Assy_Wip_Rpt)
    'lead_buckets' => [10 => 'a. 1 - 10 Days', 30 => 'b. 11 - 30 Days', PHP_INT_MAX => 'c. > 30 Days'],
];

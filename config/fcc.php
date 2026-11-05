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

];

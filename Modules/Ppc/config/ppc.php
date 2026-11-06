<?php

return [
    // Columns of the desktop standard time tables
    'std_columns' => [
        'actuator' => ['A', 'B', 'C', 'CE', 'D'],
        'accessory' => ['A_1_4', 'A_6', 'B_3_8', 'B_1_2', 'B_10', 'C_3_8', 'C_1_2', 'C_3_4', 'D_1_2', 'D_3_4', 'G_1_4', 'G_3_8', 'H_3_8', 'J_3_8', 'J_1_2', 'K_1_2', 'K_3_8'],
        'valve' => ['Inch1_2', 'Inch3_4', 'Inch6_8', 'Inch10_12', 'Inch14_16', 'Inch18_24'],
    ],

    // AO type codes: what comes before and after each step, as the desktop print shows
    'flow' => [
        '1' => ['-', 'Actuator Painting'],
        '2' => ['Actuator Assembly', 'Hydro Test'],
        '3' => ['Hydro Test', 'Valve Assembly'],
        '4' => ['Actuator Painting', 'Accessories & Tubing'],
        '5' => ['Accessories & Tubing', 'Valve Painting'],
        '6' => ['Valve Assembly', '-'],
    ],

    // Actuator work: the actuator decides the standard time. Painting needs a Paint Index.
    'actuator_types' => ['1', '2', '3'],
    'painting_types' => ['2', '6'],
    'witness' => ['NA', 'W1', 'W2'],
];

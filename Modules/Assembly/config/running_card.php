<?php

// Assembly running card tabs (C# Production "Assembly Running Card", tables ARC_*). Each tab has plain fields (f),
// grids of rows x columns (g) and sign-offs, an employee with a date (s). Saved as JSON in asm_running_cards.data.
// Extras (desktop changes of Dec 2026):
//   choices  - a plain field picked from a list (code => label)
//   emp      - plain fields that hold an employee code
//   names    - grid row labels that follow a plain field (valve type); an empty label hides that row
//   hide     - grid columns kept in the data but not shown or printed
//   x        - extra rows the user adds (up to max), each with the given columns
//   s_title  - heading of the sign-off table; s_from - tab the sign-offs were saved under before they moved here
//   on_valve - fields shown on the Valve details tab (no tab button of their own)

$paint = fn (string $title) => [
    'title' => $title,
    'f' => [ // ARC_PaintCertification / ARC_ACTPaintCertification
        'surface_standard' => 'Surface standard', 'salt_contamination' => 'Salt contamination', 'surface_preparation' => 'Surface preparation',
        'dust_level' => 'Dust level', 'blasting_abrasive' => 'Blasting abrasive', 'rub_test' => 'Rub test',
        'abrasive_contamination' => 'Abrasive contamination', 'surface_profile_height' => 'Surface profile height',
    ],
    'g' => [
        'weather' => ['title' => 'Weather condition', // ARC_WeatherCondition / ARC_ATCWeatherCondition
            'rows' => ['blasting' => 'Blasting', 'primer' => 'Primer', 'top' => 'Top coat', 'final' => 'Final coat'],
            'cols' => ['ambient' => 'Ambient temp', 'surface' => 'Surface temp', 'dew' => 'Dew point', 'rh' => 'RH %', 'at' => 'Date / time']],
        'coating' => ['title' => 'Painting / coating report', // ARC_PaintingCoatingReport / ARC_ACTPaintingCoatingReport
            'rows' => ['primer' => 'Primer', 'top' => 'Top coat', 'final' => 'Final coat'],
            'cols' => ['make' => 'Paint make', 'generic' => 'Generic type', 'product' => 'Product', 'batch' => 'Batch no', 'expiry' => 'Expiry date', 'expiry2' => 'Expiry date 2',
                'coats' => 'No of coats', 'curing' => 'Curing period', 'req_dft' => 'Required DFT', 'act_dft' => 'Actual DFT', 'colour' => 'Colour code']],
    ],
    's' => ['performed' => 'Performed by', 'inspected' => 'Inspected by', 'reviewed' => 'Reviewed / verified by'],
];

// Material traceability row names by valve type (desktop DLL\ValveComponents.cs). Rows keep their historical keys.
$components = ['rows' => ['body', 'bonnet', 'plug', 'seat', 'cage', 'studs', 'nuts', 'row8'],
    'G' => ['Body', 'Bonnet', 'Stem', 'Plug', 'Cage/Clamp', 'Seat', 'Stud', 'Nut'],
    'B' => ['Body', 'Disc', 'Drive Shaft', '', 'Stud', 'Nut', 'Cover Plate', ''],
    '' => ['Body', 'Bonnet/Disc', 'Plug/Shaft', 'Seat/Shaft', 'Cage/Clamp', 'Studs', 'Nuts', ''],
];
$byType = fn (string $type) => array_combine($components['rows'], $components[$type]);

return [
    'valve' => ['title' => 'Serial numbers', 'on_valve' => true, // ARC_AssemblyRunningCardMaster.ACTSerialNo / PositionerSerialNo
        'f' => ['act_serial' => 'Actuator serial no', 'positioner_serial' => 'Positioner serial no']],
    'material' => ['title' => 'Material traceability', // ARC_MaterialTraceabilityDetails (+ Convaltype, row 8, ARC_MaterialTraceabilityAdditional)
        'f' => ['valve_type' => 'Valve type'],
        'choices' => ['valve_type' => ['G' => 'Globe', 'B' => 'Butterfly']],
        'g' => ['parts' => ['title' => 'Material traceability',
            'rows' => $byType(''),
            'names' => ['field' => 'valve_type', 'G' => $byType('G'), 'B' => $byType('B'), '' => $byType('')],
            'cols' => ['part' => 'Part number', 'mat' => 'Mat code', 'heat' => 'Heat no', 'unique' => 'FCC unique no', 'ndt' => 'NDT no']]],
        'x' => ['title' => 'Additional components', 'max' => 3,
            'cols' => ['component' => 'Component', 'part' => 'Part number', 'mat' => 'Mat code', 'heat' => 'Heat no', 'unique' => 'FCC unique no', 'ndt' => 'NDT no']],
    ],
    'fat' => ['title' => 'Factory acceptance tests', 'g' => [ // ARC_FactoryAcceptanceTests
        'tests' => ['title' => 'Factory acceptance tests',
            'rows' => ['shell' => 'Shell test', 'seat' => 'Seat leak test', 'gasket' => 'Gasket leak test', 'packing' => 'Packing leak test', 'actuator' => 'Actuator leak test'],
            'cols' => ['medium' => 'Test medium', 'pressure' => 'Test pressure', 'instrument' => 'Instrument', 'duration' => 'Duration', 'limit' => 'Allowable limit', 'result' => 'Result', 'remarks' => 'Remarks']],
    ],
        // ARC_FunctionalTests ShellTestby ... ActuatorLeakTestDate: the witness of each pressure test
        's_title' => 'Witnessed by', 's_from' => 'functional',
        's' => ['shell_test' => 'Shell test', 'seat_test' => 'Seat leak test', 'gasket_test' => 'Gasket leak test', 'packing_test' => 'Packing leak test', 'actuator_test' => 'Actuator pressure test'],
    ],
    'position' => ['title' => 'Positioner calibration', // ARC_PositionCalibration
        'f' => ['air_fail' => 'Air fail', 'signal_fail' => 'Signal fail', 'power_fail' => 'Power fail'],
        'g' => ['calibration' => ['title' => 'Input signal',
            'rows' => ['0' => '0%', '25' => '25%', '50' => '50%', '75' => '75%', '100' => '100%'],
            'cols' => ['pos_open' => 'Positioner opening', 'pos_close' => 'Positioner closing', 'db_open' => 'Deadband %', 'db_close' => 'Dead band closing',
                'linearity' => 'Linearity', 'hysteresis' => 'Hysteresis', 'pt_open' => 'Transmitter opening', 'pt_close' => 'Transmitter closing'],
            'hide' => ['db_close']]], // the report prints one Deadband % column (D.B opening); saved closing values are kept
    ],
    'functional' => ['title' => 'Functional tests', // ARC_FunctionalTests
        'f' => ['actuator_remarks' => 'Actuator function', 'pt_remarks' => 'PT function', 'solenoid_remarks' => 'Solenoid function', 'limit_switch_remarks' => 'Limit switch function',
            'sub_assembly_weight' => 'Sub assembly weight', 'valve_weight' => 'Valve weight', 'stroke_length' => 'Actual stroke length',
            'observation' => 'Observation', 'calibrated_by' => 'Calibrated by', 'remarks' => 'Remarks'],
        'emp' => ['calibrated_by'],
        'g' => ['stroke' => ['title' => 'Stroke test',
            'rows' => ['open' => 'Open', 'close' => 'Close', 'cycle' => 'Cycle'],
            'cols' => ['req' => 'Required', 'actual' => 'Actual', 'result' => 'Test result']]],
        's' => ['kit_released' => 'Kit released by', 'valve_assembled' => 'Valve assembled by', 'act_assembled' => 'Actuator assembled by', 'accessories' => 'Accessories fitted by',
            'painted' => 'Painted by', 'valve_calibration' => 'Valve calibration by'],
    ],
    'valve_paint' => $paint('Valve painting'),
    'act_paint' => $paint('Actuator painting'),
];

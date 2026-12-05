<?php

// Trim material designation (old TrimMaterialDesignationCreation): series, the materials chosen, and the component codes it gives.
// Each component and material is listed with the old column it comes from.

return [
    'series' => ['10' => 'Series 10 (Globe)', '11' => 'Series 11 (Globe)', '20' => 'Series 20 (Butterfly, double offset)', '21' => 'Series 21 (Butterfly, triple offset)'],

    // Globe valves need trim type and plug-stem connection; butterfly valves do not.
    'globe' => ['10', '11'],

    'constructions' => ['A' => 'Unbalanced', 'B' => 'Balanced', '1' => 'Unbalanced', '2' => 'Balanced', '3' => '3 Way, Unbal', '4' => '3 Way, Bal', '5' => 'Dbl Seated',
        'E' => 'Unbalanced', 'F' => 'Balanced', '20' => 'Double Offset', '30' => 'Triple Offset'],

    'materials' => [
        'filler' => ['Filler material', 'FillerMatl'], 'stem' => ['Stem material', 'StemMatl'], 'cage' => ['Cage material', 'CageMatl'],
        'seat' => ['Seat material', 'SeatMatl'], 'shaft' => ['Shaft material', 'ShaftMatl'], 'spl_process' => ['Special process', 'SplProcessTrim'],
    ],

    'components' => [
        'globe' => [
            'plug_assembly' => ['Plug assembly', 'Plug Assembly'], 'plug_r1' => ['Plug RM 1', 'PlugR1'], 'plug_r2' => ['Plug RM 2', 'PlugR2'], 'plug_r3' => ['Plug RM 3', 'PlugR3'], 'plug_r4' => ['Plug RM 4', 'PlugR4'],
            'plug_head' => ['Plug head', 'Plug Head'], 'plug_hr' => ['Plug head RM', 'PlugHR'], 'plug_hr1' => ['Plug head RM 2', 'PlugHR1'], 'plug_stem' => ['Plug stem', 'Plug Stem'], 'plug_sr' => ['Plug stem RM', 'PlugSR'],
            'seat' => ['Seat', 'Seat'], 'seat_r' => ['Seat RM', 'SeatR'], 'cage' => ['Cage', 'Cage'], 'cage_r' => ['Cage RM', 'CCR'],
            'cage1' => ['Cage 1', 'Cage1'], 'cage1_r' => ['Cage 1 RM', 'C1R'], 'cage2' => ['Cage 2', 'Cage2'], 'cage2_r' => ['Cage 2 RM', 'C2R'],
            'cage3' => ['Cage 3', 'Cage3'], 'cage3_r' => ['Cage 3 RM', 'C3R'], 'cage4' => ['Cage 4', 'Cage4'], 'cage4_r' => ['Cage 4 RM', 'C4R'],
            'soft_seat' => ['Soft seat', 'SoftSeat'], 'seat_retainer' => ['Seat retainer', 'SeatRetainer'], 'seat_rr' => ['Seat retainer RM', 'SeatRR'],
            'seal_retainer' => ['Seal retainer', 'SealRetainer'], 'seal_rr' => ['Seal retainer RM', 'SealRR'], 'trim_spacer' => ['Trim spacer', 'TrimSpacer'],
            'trim_guard' => ['Trim guard', 'TrimGuard'], 'guide_bush' => ['Guide bush', 'GuideBush'],
        ],
        'butterfly' => [
            'disc_assembly' => ['Disc assembly', 'DiscAssembly'], 'disc_assy_rm' => ['Disc assembly RM', 'DiscAssyRM'], 'disc_mc' => ['Disc M/C', 'DiscMC'], 'disc_rm' => ['Disc RM', 'DiscRM'],
            'drive_shaft' => ['Drive shaft', 'DriveShaft'], 'drive_shaft_rm' => ['Drive shaft RM', 'DriveShaftRM'], 'non_drive_shaft' => ['Non-drive shaft', 'NonDriveShaft'],
            'non_drive_shaft_rm' => ['Non-drive shaft RM', 'NonDriveShaftRM'], 'taper_pin' => ['Taper pin', 'TaperPin'], 'disc_spacer' => ['Disc spacer', 'DiscSpacer'],
            'body_seal_tov' => ['Body seal (TOV)', 'BodySealTOV'], 'body_seal_tov_rm' => ['Body seal (TOV) RM', 'BodySealTOVRM'],
            'seat_retainer' => ['Seat retainer', 'SeatRetainer'], 'seat_rr' => ['Seat retainer RM', 'SeatRR'], 'seal_retainer' => ['Seal retainer', 'SealRetainer'], 'seal_rr' => ['Seal retainer RM', 'SealRR'],
        ],
    ],

    'cost_materials' => ['wcb' => 'WCB', 'cf8m' => 'CF8M', 'lcb' => 'LCB', 'a4' => '4A', 'a6' => '6A'],
];

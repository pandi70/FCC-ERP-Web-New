<?php

/*
| PPC master tables (desktop "List of Master Tables" and the Masters menu). Same layout as Purchase:
| field => [label, type, extra, required]. Types: text (extra = max length), int, num, bool, select (extra = source).
*/
$columns = (require __DIR__.'/ppc.php')['std_columns'];
$times = function (string $kind, string $label) use ($columns): array {
    $fields = ['code' => ['Activity', 'select', 'activities', true]];
    foreach ($columns[$kind] as $column) {
        $fields[$column] = [str_replace('_', ' ', $column), 'int'];
    }

    return ['label' => $label, 'table' => "ppc_std_times_{$kind}", 'order' => 'code', 'search' => ['code'], 'fields' => $fields + ['active' => ['Active', 'bool']]];
};

$simple = fn (string $label, string $table, int $length, array $extra = []) => [
    'label' => $label, 'table' => $table, 'order' => 'code',
    'fields' => ['code' => ['Code', 'text', $length, true], 'description' => ['Description', 'text', 100, true]] + $extra,
];

return [
    'activities' => [
        'label' => 'Activity', 'table' => 'ppc_activities', 'old' => 'PPC_Masters_Activity', 'order' => 'code',
        'fields' => [
            'ao_type' => ['AO type', 'select', 'ao_types', true], 'code' => ['Code', 'text', 5, true], 'description' => ['Description', 'text', 60, true],
            'variant_code' => ['Variant', 'text', 4, true], 'level' => ['Level', 'int', null, true], 'ref_docs' => ['Reference document', 'text', 40, true], 'active' => ['Active', 'bool'],
        ],
    ],
    'variants' => [
        'label' => 'Activity Variants', 'table' => 'ppc_variants', 'old' => 'PPC_Masters_Variants', 'order' => 'ao_type', 'unique' => ['ao_type', 'code'],
        'fields' => ['ao_type' => ['AO type', 'select', 'ao_types', true], 'code' => ['Code', 'text', 4, true], 'description' => ['Description', 'text', 100, true], 'active' => ['Active', 'bool']],
    ],
    'leaddays' => [
        'label' => 'Activity Leaddays', 'table' => 'ppc_activity_leaddays', 'old' => 'PPC_Masters_ActivityLeaddays', 'order' => 'code', 'search' => ['code'],
        'fields' => ['code' => ['Activity', 'select', 'activities', true], 'inch1to4' => ['1 to 4 inch', 'num', null, true], 'inch6to14' => ['6 to 14 inch', 'num', null, true], 'inch16up' => ['16 inch and above', 'num', null, true], 'active' => ['Active', 'bool']],
    ],
    'std-actuator' => $times('actuator', 'Std Time: Actuator'),
    'std-accessory' => $times('accessory', 'Std Time: Accessories'),
    'std-valve' => $times('valve', 'Std Time: Valve'),
    'paints' => [
        'label' => 'Paint', 'table' => 'ppc_paints', 'old' => 'PPC_Master_Paint', 'order' => 'code',
        'fields' => [
            'code' => ['Paint part number', 'text', 60, true], 'description' => ['Product name', 'text', 60, true], 'generic_name' => ['Generic name', 'text', 60, true], 'curing_period' => ['Curing period', 'num', null, true],
            'thinner_part' => ['Thinner part number', 'text', 60, true], 'pot_life' => ['Pot life', 'text', 10, true], 'mixing_ratio' => ['Mixing ratio', 'text', 15, true], 'colour_code' => ['Colour shade', 'select', 'colours', true],
            'vol_solids' => ['Volume of solids', 'int', null, true], 'active' => ['Active', 'bool'],
        ],
    ],
    'coatings' => [
        'label' => 'Coating System', 'table' => 'ppc_coating_systems', 'old' => 'PPC_Master_Coatingsys', 'order' => 'code', 'unique' => ['code', 'coat_seq'], 'search' => ['code', 'paint_part'],
        'fields' => [
            'code' => ['Coating code', 'text', 8, true], 'coat_seq' => ['Coat sequence', 'int', null, true], 'paint_part' => ['Paint', 'select', 'paints', true], 'coats' => ['No. of coats', 'int', null, true],
            'dft' => ['DFT', 'int', null, true], 'colour_code' => ['Colour shade', 'select', 'colours', false], 'active' => ['Active', 'bool'],
        ],
    ],
    'colours' => $simple('Colour Shade', 'ppc_colour_shades', 4, ['active' => ['Active', 'bool']]),
    'test-equipment' => [
        'label' => 'Test Equipments', 'table' => 'ppc_test_equipment', 'old' => 'PPC_Master_TestEquipments', 'order' => 'ao_type', 'unique' => ['ao_type', 'size', 'rating', 'part_number'], 'search' => ['part_number'],
        'fields' => [
            'ao_type' => ['AO type', 'select', 'ao_types', true], 'size' => ['Size', 'int', null, true], 'rating' => ['Rating', 'int', null, true], 'part_number' => ['Part number', 'text', 60, true],
            'end_finish' => ['End finish', 'text', 15, true], 'new_condition' => ['New condition', 'bool'], 'active' => ['Active', 'bool'],
        ],
    ],
    'res-groups' => $simple('Resource Group', 'ppc_res_groups', 4, ['test' => ['Test', 'bool'], 'fasteners' => ['Fasteners', 'bool'], 'others' => ['Others', 'bool']]),
    'res-sub-groups' => [
        'label' => 'Resource Sub-Group', 'table' => 'ppc_res_sub_groups', 'old' => 'PPC_Master_ResSubGroup', 'order' => 'group_code', 'unique' => ['group_code', 'code'],
        'fields' => ['group_code' => ['Resource group', 'select', 'res_groups', true], 'code' => ['Code', 'text', 4, true], 'description' => ['Description', 'text', 60, true]],
    ],
    'test-res-maps' => [
        'label' => 'Test & Resource Mapping', 'table' => 'ppc_test_res_maps', 'old' => 'PPC_TestResMapping', 'order' => 'test_code', 'unique' => ['test_code', 'group_code', 'sub_group_code'], 'search' => ['test_code'],
        'fields' => ['test_code' => ['Test', 'select', 'tests', true], 'group_code' => ['Resource group', 'select', 'res_groups', true], 'sub_group_code' => ['Sub-group code', 'text', 4, true]],
    ],
    'tests' => [
        'label' => 'Test Description', 'table' => 'ppc_test_descriptions', 'old' => 'PlnTestDescription', 'order' => 'code',
        'fields' => [
            'code' => ['Code', 'text', 4, true], 'description' => ['Description', 'text', 100, true], 'ref_doc' => ['Reference document', 'text', 60, false], 'type_code' => ['Test type', 'select', 'test_types', false],
            'responsibility' => ['Responsibility', 'select', 'responsibilities', false], 'validation' => ['Validation', 'bool'], 'active' => ['Active', 'bool'],
        ],
    ],
    'ao-types' => $simple('AO Type', 'ppc_ao_types', 2, ['active' => ['Active', 'bool']]),
    'ao-statuses' => $simple('AO Status', 'ppc_ao_statuses', 2, ['active' => ['Active', 'bool']]),
    'calib' => $simple('Calibration Status', 'ppc_calib_statuses', 2),
    'inst-types' => $simple('Instrument Type', 'ppc_inst_types', 2),
    'test-types' => $simple('Test Type', 'ppc_test_types', 2),
    'responsibilities' => $simple('Test Responsibility', 'ppc_test_responsibilities', 2),
    'scopes' => $simple('TPI Scope', 'ppc_scopes', 2),
];

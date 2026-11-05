<?php

/*
| Purchase master tables (desktop "Masters Table" and PurchaseMaster): one screen lists and edits
| each of them. field => [label, type, extra, required]
|   types: text (extra = max length), int, bool, select (extra = source), kinds (PO kinds checkboxes)
|   select sources: part_groups (pur_part_groups), natures (pur_natures), assessment_types (below)
*/
return [
    'part-groups' => [
        'label' => 'Part Group', 'table' => 'pur_part_groups', 'old' => 'Part_Group_category', 'order' => 'code',
        'fields' => [
            'code' => ['Code', 'text', 4, true], 'description' => ['Description', 'text', 70, true],
            'part_category' => ['Part category', 'text', 4, false], 'plan_category' => ['Plan category', 'text', 20, false],
            'critical_part' => ['Critical part', 'bool'], 'outsourced' => ['Outsourced activity / process', 'bool'],
        ],
    ],
    'part-sub-groups' => [
        'label' => 'Part Sub Group', 'table' => 'pur_part_sub_groups', 'old' => 'Part_Sub_Group_category', 'order' => 'group_code',
        'unique' => ['group_code', 'code'],
        'fields' => [
            'group_code' => ['Part group', 'select', 'part_groups', true], 'code' => ['Code', 'text', 4, true],
            'description' => ['Description', 'text', 70, true], 'criticality' => ['Critical', 'bool'], 'rm_category' => ['RM category', 'bool'],
        ],
    ],
    'natures' => [
        'label' => 'Nature of Purchase', 'table' => 'pur_natures', 'old' => 'GRNNatureofpurchase', 'order' => 'code',
        'fields' => [
            'code' => ['Code', 'text', 4, true], 'description' => ['Description', 'text', 40, true], 'capital' => ['Capital (not revenue)', 'bool'],
            'po_kinds' => ['Allowed on POs', 'kinds'], 'tds_pct' => ['TDS %', 'int'], 'asset_expenses' => ['Asset / expenses', 'text', 35, false],
            'heading' => ['Heading', 'text', 35, false], 'subheading' => ['Sub heading', 'text', 35, false], 'order_by' => ['Order', 'int'],
        ],
    ],
    'amend-reasons' => [
        'label' => 'PO Amendment Reason', 'table' => 'pur_amend_reasons', 'old' => 'Pur_AmendReasonMaster', 'order' => 'code',
        'fields' => ['code' => ['Code', 'int', null, true], 'description' => ['Description', 'text', 35, true], 'is_active' => ['Active', 'bool']],
    ],
    'fail-reasons' => [
        'label' => 'Failure Reason', 'table' => 'pur_fail_reasons', 'old' => 'Pur_Master_FailReason', 'order' => 'code',
        'fields' => ['code' => ['Code', 'int', null, true], 'description' => ['Description', 'text', 40, true], 'is_active' => ['Active', 'bool']],
    ],
    'assessment-methods' => [
        'label' => 'Assessment Method', 'table' => 'pur_assessment_methods', 'old' => 'Pur_SupAssesmentmaster', 'order' => 'code',
        'fields' => [
            'code' => ['Code', 'int', null, true], 'description' => ['Description', 'text', 40, true],
            'assessment_type' => ['Assessment type', 'select', 'assessment_types', true], 'criteria_ref' => ['Criteria ref', 'int'], 'is_active' => ['Active', 'bool'],
        ],
    ],
    'assessment-agendas' => [
        'label' => 'Assessment Agenda', 'table' => 'pur_assessment_agendas', 'old' => 'Pur_Master_Assesmentagenda', 'order' => 'code',
        'fields' => ['code' => ['Code', 'int', null, true], 'description' => ['Description', 'text', 60, true], 'is_active' => ['Active', 'bool']],
    ],
    'misc-activities' => [
        'label' => 'Miscellaneous Activity', 'table' => 'pur_misc_activities', 'old' => 'Miscelleneous_Activity', 'order' => 'code',
        'fields' => [
            'code' => ['Code', 'text', 6, true], 'description' => ['Description', 'text', 40, true],
            'nature_code' => ['Nature of purchase', 'select', 'natures', false], 'is_active' => ['Active', 'bool'],
        ],
    ],

    // PO kinds a nature of purchase can be used on (GRNNatureofpurchase *_Po flags)
    'po_kinds' => [
        'inventory' => 'Inventory', 'subcontract' => 'Sub-contract', 'import' => 'Import', 'miscellaneous' => 'Miscellaneous', 'merchant' => 'Merchant',
        'subcontract_shoporder' => 'Sub-contract shop order', 'csp' => 'CSP', 'subcontract_special' => 'Sub-contract special',
        'miscellaneous_foreign' => 'Miscellaneous foreign currency', 'subcontract_import' => 'Sub-contract import', 'voucher' => 'Voucher', 'journal' => 'Journal',
    ],
    'assessment_types' => [1 => 'Initial assessment', 2 => 'Re-assessment', 3 => 'Scope addition'],
];

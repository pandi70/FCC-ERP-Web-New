<?php

/*
| Bill of Materials masters (desktop "03. Bill Of Materials", menu Masters) and how
| their old SQL Server tables are imported.
|
| An import file (Excel or CSV) has the old column names in row 1, exactly as SSMS
| exports them ("Save results as" with headers, or a SELECT * pasted into Excel).
| Column names are matched without regard to case. Old columns that are not mapped
| here are kept in the record's `extra` JSON, so nothing from the old data is lost.
|
|   sources   old table => [old column => [new column, type]]   (types: s, i, d, b, t)
|   key       new column(s) that identify a record; rows are inserted or updated by it
|   replace   for trees and clusters: all rows of each tree / cluster in the file
|             replace the rows already stored for it
|   approval  the old IssueForApproval / ReturnforCorrection / Approved flags give the
|             approval status (approved, returned, awaiting, draft)
|   list      columns of the list screen; search = columns the search box looks in
*/

$audit = [
    'Createdby' => ['created_by_code', 's'], 'CreatedDt' => ['legacy_created_at', 't'],
    'Approvedby' => ['approved_by_code', 's'], 'ApprovedDt' => ['legacy_approved_at', 't'],
    'LastModifiedBy' => ['modified_by_code', 's'], 'LastModifiedDt' => ['legacy_modified_at', 't'],
];

return [
    'part-codes' => [
        'label' => 'Part Codes', 'singular' => 'Part code', 'icon' => 'fa-solid fa-puzzle-piece',
        'table' => 'bom_part_codes', 'key' => ['part_code'], 'approval' => true,
        'sources' => [
            'PartCodeMaster' => [
                'ActualPartCode' => ['part_code', 's'], 'SuggestedPartCode' => ['suggested_part_code', 's'],
                'PIN' => ['pin', 's'], 'KeyNumber' => ['key_number', 's'], 'RunningNumber' => ['running_number', 's'],
                'Description' => ['description', 's'], 'PartCategory' => ['part_category', 's'], 'PartType' => ['part_type', 's'],
                'PartStatus' => ['part_status', 's'], 'GroupCode' => ['group_code', 's'], 'Unit' => ['uom', 's'],
                'BrishCode' => ['brish_code', 's'], 'RefDocument' => ['ref_document', 's'], 'IssueNo' => ['issue_no', 's'],
                'RefDocStatus1' => ['ref_doc_status', 's'], 'Weight' => ['weight', 'd'], 'SpecialPartRemarks' => ['special_remarks', 's'],
                'SubPartCode1' => ['sub_part_code1', 's'], 'SubPartCode2' => ['sub_part_code2', 's'],
                'SubPartCode3' => ['sub_part_code3', 's'], 'SubPartCode4' => ['sub_part_code4', 's'],
                'RSpare' => ['rspare', 'b'], 'ManualTree' => ['manual_tree', 'b'], 'PartDesigned' => ['part_designed', 'b'],
                'ToolingPaternRequired' => ['tooling_pattern_required', 'b'], 'PRC_Code' => ['kind', 's'],
            ] + $audit,
        ],
        // Desktop menu "Part Code" is the product parts; resource and customer part numbers have their own pages
        'filter' => ['kind' => 'P'],
        // A part code still awaiting approval may only have a suggested code
        'key_fallback' => ['part_code' => 'suggested_part_code'],
        'list' => ['part_code' => 'Part code', 'description' => 'Description', 'pin' => 'PIN', 'part_type' => 'Part type', 'uom' => 'UOM', 'ref_document' => 'Ref document'],
        'search' => ['part_code', 'description', 'pin', 'key_number', 'ref_document'],
        'reference' => ['pin' => 'pin', 'part_type' => 'part_type', 'part_status' => 'part_status', 'part_category' => 'part_category'],
    ],

    // Same table as part codes (PartCodeMaster), shown and created on their own pages; imported with part codes.
    'resource-codes' => [
        'label' => 'Resource Part Numbers', 'singular' => 'Resource part number', 'icon' => 'fa-solid fa-toolbox',
        'table' => 'bom_part_codes', 'key' => ['part_code'], 'approval' => true, 'variant_of' => 'part-codes', 'filter' => ['kind' => 'R'],
        'list' => ['part_code' => 'Resource part number', 'description' => 'Description', 'pin' => 'Sub category', 'part_type' => 'Part type', 'uom' => 'UOM'],
        'search' => ['part_code', 'description', 'pin'],
        'reference' => ['pin' => 'resource_table', 'part_type' => 'part_type', 'part_status' => 'part_status', 'part_category' => 'part_category'],
    ],
    'customer-codes' => [
        'label' => 'Customer Part Numbers', 'singular' => 'Customer part number', 'icon' => 'fa-solid fa-handshake',
        'table' => 'bom_part_codes', 'key' => ['part_code'], 'approval' => true, 'variant_of' => 'part-codes', 'filter' => ['kind' => 'C'],
        'list' => ['part_code' => 'Part code', 'suggested_part_code' => 'Customer part number', 'pin' => 'Customer', 'description' => 'Description', 'part_type' => 'Part type'],
        'search' => ['part_code', 'suggested_part_code', 'description', 'pin'],
        'reference' => ['pin' => 'customer', 'part_type' => 'part_type', 'part_status' => 'part_status', 'part_category' => 'part_category'],
    ],

    'material-codes' => [
        'label' => 'Material Codes', 'singular' => 'Material code', 'icon' => 'fa-solid fa-flask',
        'table' => 'bom_material_codes', 'key' => ['mat_code'], 'approval' => true,
        'sources' => [
            'MaterialCodeMaster' => [
                'Matcode' => ['mat_code', 's'], 'MatDescription' => ['description', 's'], 'AddDescription' => ['add_description', 's'],
                'MaterialGroup' => ['material_group', 's'], 'MaterialForm' => ['material_form', 's'], 'MaterialGrade' => ['material_grade', 's'],
                'BaseSpec' => ['base_spec', 's'], 'MaterialFlag' => ['material_flag', 's'], 'PartType' => ['part_type', 's'],
                'MaterialStatus' => ['material_status', 's'], 'StdSpl' => ['std_spl', 's'], 'NACE' => ['nace', 's'], 'PED' => ['ped', 's'],
                'API' => ['api', 's'], 'ImpactTest' => ['impact_test', 's'], 'RefDocs' => ['ref_docs', 's'], 'IssueNo' => ['issue_no', 's'],
                'SpecialPartRemarks' => ['special_remarks', 's'], 'Inactivereason' => ['inactive_reason', 's'],
                'SubMaterialCode1' => ['sub_material_code1', 's'], 'SubMaterialCode2' => ['sub_material_code2', 's'],
                'SubMaterialCode3' => ['sub_material_code3', 's'], 'SubMaterialCode4' => ['sub_material_code4', 's'],
            ] + $audit,
        ],
        'list' => ['mat_code' => 'Material code', 'description' => 'Description', 'material_group' => 'Group', 'material_form' => 'Form', 'material_grade' => 'Grade', 'base_spec' => 'Base spec'],
        'search' => ['mat_code', 'description', 'base_spec', 'material_grade'],
        // field => list, or [list, field whose value prefixes the code]
        'reference' => ['material_group' => 'material_group', 'material_form' => 'material_form', 'material_grade' => ['material_grade', 'material_flag'], 'part_type' => 'part_type'],
    ],

    'batch-codes' => [
        'label' => 'Batch Codes', 'singular' => 'Batch code', 'icon' => 'fa-solid fa-layer-group',
        'table' => 'bom_batch_codes', 'key' => ['batch_code', 'revision_no', 'sno'], 'approval' => false,
        'sources' => [
            'BOMBatchcodeMaster' => [
                'BatchCode' => ['batch_code', 's'], 'RevisionNo' => ['revision_no', 's'], 'Sno' => ['sno', 'i'],
                'Description' => ['description', 's'], 'RefDocs' => ['ref_docs', 's'], 'Issueno' => ['issue_no', 's'],
                'Entrybycode' => ['created_by_code', 's'], 'Entrybydate' => ['legacy_created_at', 't'],
                'Approvedby' => ['approved_by_code', 's'], 'Approveddt' => ['legacy_approved_at', 't'],
            ],
        ],
        'defaults' => ['revision_no' => '0', 'sno' => 0],
        'list' => ['batch_code' => 'Batch code', 'revision_no' => 'Rev', 'sno' => 'S.no', 'description' => 'Description', 'ref_docs' => 'Ref docs', 'approved_by_code' => 'Approved by'],
        'search' => ['batch_code', 'description', 'ref_docs'],
    ],

    'part-numbers' => [
        'label' => 'Part Numbers', 'singular' => 'Part number', 'icon' => 'fa-solid fa-barcode',
        'table' => 'bom_part_numbers', 'key' => ['part_number'], 'approval' => true,
        // The BOM side (PartNumberMaster) and the stores / costing side (PartNumDetailMaster)
        // are one record here; each import only updates the columns its file has.
        'sources' => [
            'PartNumberMaster' => [
                'PartNum' => ['part_number', 's'], 'PartCode' => ['part_code', 's'], 'MatCode' => ['mat_code', 's'],
                'BatchCode' => ['batch_code', 's'], 'CertCode' => ['cert_code', 's'], 'PartType' => ['part_type', 's'],
                'Partcategory' => ['part_category', 's'], 'Description' => ['description', 's'], 'PartName' => ['part_name', 's'],
                'Partstatus' => ['part_status', 's'], 'BOMnumber' => ['bom_number', 's'], 'PnUsedNBOM' => ['used_in_bom', 'b'],
                'Itemcost' => ['item_cost', 'd'], 'Batchsize' => ['batch_size', 'd'], 'EstimatedCost' => ['estimated_cost', 'd'], 'EstimatedWeight' => ['estimated_weight', 'd'],
                'RecommentedStock' => ['recommended_stock', 'd'], 'recspare' => ['rec_spare', 'b'], 'InActiveReason' => ['inactive_reason', 's'],
            ] + $audit,
            'PartNumDetailMaster' => [
                'PartNum' => ['part_number', 's'], 'PartCode' => ['part_code', 's'], 'Mat_Code' => ['mat_code', 's'],
                'Cert_Code' => ['cert_code', 's'], 'TPI_Code' => ['tpi_code', 's'], 'Description' => ['description', 's'],
                'umMeasurement' => ['uom', 's'], 'SafetyStock' => ['safety_stock', 'd'], 'GLCode' => ['gl_code', 's'], 'Tariff' => ['tariff', 's'],
                'Itemcost' => ['item_cost', 'd'], 'Batchprocesscost' => ['batch_process_cost', 'd'], 'Batchsize' => ['batch_size', 'd'],
                'EstimatedCost' => ['estimated_cost', 'd'], 'HeatNoReq' => ['heat_no_req', 'b'], 'partstatus' => ['part_status', 's'],
                'recspare' => ['rec_spare', 'b'], 'InActiveReason' => ['inactive_reason', 's'], 'Automation' => ['automation', 'b'],
                'Createdbyempcode' => ['created_by_code', 's'], 'Createddate' => ['legacy_created_at', 't'],
            ],
        ],
        'list' => ['part_number' => 'Part number', 'description' => 'Description', 'part_code' => 'Part code', 'mat_code' => 'Material code', 'uom' => 'UOM', 'item_cost' => 'Item cost'],
        'search' => ['part_number', 'description', 'part_code', 'mat_code', 'part_name'],
        'reference' => ['part_type' => 'part_type', 'part_status' => 'part_status', 'part_category' => 'part_category'],
    ],

    'trees' => [
        'label' => 'Trees', 'singular' => 'Tree', 'icon' => 'fa-solid fa-sitemap',
        'table' => 'bom_tree_items', 'key' => ['tree_no', 'order_by', 'child_part_number'], 'approval' => false, 'replace' => 'tree_no',
        'sources' => [
            'PartnumberTreeMaster' => [
                'TreeNo' => ['tree_no', 's'], 'PartnumberTree' => ['parent_part_number', 's'], 'PartnumberSub' => ['child_part_number', 's'],
                'Orderby' => ['order_by', 'i'], 'Qty' => ['qty', 'd'], 'PartType' => ['part_type', 's'], 'LeadDays' => ['lead_days', 'i'],
                'calcleaddays' => ['calc_lead_days', 'i'], 'Treetotalqtyreq' => ['total_qty_required', 'd'], 'TreeCreatedByBOM' => ['created_by_bom', 'b'],
                'EntrybyCode' => ['created_by_code', 's'], 'EntryDate' => ['legacy_created_at', 't'],
            ],
        ],
        'defaults' => ['order_by' => 0],
        'group' => ['tree_no', 'parent_part_number'],
        'search' => ['tree_no', 'parent_part_number', 'child_part_number'],
    ],

    'clusters' => [
        'label' => 'Clusters', 'singular' => 'Cluster', 'icon' => 'fa-solid fa-cubes',
        'table' => 'bom_cluster_items', 'key' => ['cluster_no', 'order_by', 'child_part_number'], 'approval' => false, 'replace' => 'cluster_no',
        'sources' => [
            'PartnumberClusterMaster' => [
                'ClusterNo' => ['cluster_no', 's'], 'PartnumberCluser' => ['parent_part_number', 's'], 'PartnumberSub' => ['child_part_number', 's'],
                'Orderby' => ['order_by', 'i'], 'Qty' => ['qty', 'd'], 'PartType' => ['part_type', 's'], 'LeadDays' => ['lead_days', 'i'],
                'calcleaddays' => ['calc_lead_days', 'i'], 'recspare' => ['rec_spare', 'b'],
                'EntrybyCode' => ['created_by_code', 's'], 'EntryDate' => ['legacy_created_at', 't'],
            ],
        ],
        'defaults' => ['order_by' => 0],
        'group' => ['cluster_no', 'parent_part_number'],
        'search' => ['cluster_no', 'parent_part_number', 'child_part_number'],
    ],

    // Small code lists used by the masters above: list => [old table, code column, name column]
    'reference' => [
        'label' => 'Reference Lists', 'singular' => 'Reference value', 'icon' => 'fa-solid fa-list-ul',
        'table' => 'bom_reference_values', 'key' => ['list', 'code'], 'approval' => false,
        'lists' => [
            'pin' => ['PIN', 'PartCodePinMaster', 'PIN', 'Description'],
            'part_type' => ['Part type', 'BOM_Auto_PartType', 'PartTypeCode', 'PartType'],
            'part_status' => ['Part status', 'BOM_Auto_PartStatus', 'Sno', 'PartStatus'],
            'part_category' => ['Part category', 'BOM_Auto_PartCategory', 'Sno', 'PartCategory'],
            'material_group' => ['Material group', 'MaterialGroupMaster', 'BrishCode', 'MaterialGroup'],
            'material_form' => ['Material form', 'MaterialFormMaster', 'TrimMaterialFormSno', 'TrimMaterialForm'],
            'material_flag' => ['Material category (flag)', 'MaterialFlagMaster', 'MaterialFlag', 'MaterialDescription'],
            // Used by the creation screens
            'part_group' => ['Part group (product part codes)', 'Part_Group_category', 'Code', 'Description'],
            'component_table' => ['Component table (Brisch key)', 'MasterTableComponent', 'TableNo', 'Tablename'],
            'resource_table' => ['Resource sub category', 'Resourcecategorymaster', 'TableNo', 'Resource_Subcategory'],
            'customer' => ['Customer (customer part numbers)', 'Customeridtbl', 'Customerid', 'Customername'],
            // Chemistry and mechanical codes share numbers: one old table, two lists (5th item = row filter)
            'chemistry' => ['Chemistry', 'ECCodeChemMech', 'Code', 'Description', ['MCChemistry' => '1']],
            'mechanical' => ['Mechanical', 'ECCodeChemMech', 'Code', 'Description', ['MCMechanical' => '1']],
            'base_spec' => ['Base spec', 'ECCodeBaseSpecBB', 'Code', 'Description'],
            'component_group' => ['Component group', 'MaterialCodeCMCComponentGrp', 'Code', 'Description'],
            'component_category' => ['Component category', 'MaterialCodeCMCComponentCategory', 'Code', 'Description'],
            'certification' => ['Certification', 'BOM_Auto_Certification', 'Code', 'Description'],
            'tpi' => ['TPI', 'TPIMaster', 'TPICode', 'TPIDesc'],
            // A grade code is only unique within its material flag (M01, M03 ...): stored as "M01-01"
            'material_grade' => ['Material grade', 'MaterialGradeMaster', ['MaterialFlag', 'Code'], 'MaterialGrade'],
        ],
        'list' => ['list' => 'List', 'code' => 'Code', 'name' => 'Name'],
        'search' => ['code', 'name'],
    ],
];

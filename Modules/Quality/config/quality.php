<?php

return [
    // QCstatusoption id => the GRN line quantity it must add up to (desktop "QC status is not matched with disposition quantity")
    'option_quantity' => [10 => 'qty_quarantine', 1 => 'qty_quarantine_accepted', 2 => 'qty_rejected', 3 => 'qty_rework', 4 => 'qty_scrap', 5 => 'qty_nrdc'],

    // GRNQCstatus reason columns
    'issues' => [
        'docnotrecd' => 'Document not received', 'documentcorrection' => 'Document correction', 'dimensionalissue' => 'Dimensional issue', 'crack' => 'Crack',
        'materialissue' => 'Material issue', 'blow_holes_porosity' => 'Blow holes / porosity', 'shrinkage' => 'Shrinkage', 'core_mismatch_offset' => 'Core mismatch / offset',
        'rt_utissue' => 'RT / UT issue', 'mtptissue' => 'MT / PT issue', 'hydroleak' => 'Hydro leak', 'weldingissue' => 'Welding issue', 'visualissue' => 'Visual issue',
        'nutfoul' => 'Nut foul', 'identifytraceissue' => 'Identification / traceability', 'ecoissue' => 'ECO issue', 'handlingdamage' => 'Handling damage',
        'assemblypurpose' => 'Assembly purpose', 'chemistryissue' => 'Chemistry issue', 'mechanicaltestissue' => 'Mechanical test issue', 'hardnessissue' => 'Hardness issue',
        'heattreatmentissue' => 'Heat treatment issue', 'corrosiontestissue' => 'Corrosion test issue', 'microscopictestissue' => 'Microscopic test issue',
        'wrongmaterial' => 'Wrong material', 'processincomplete' => 'Process incomplete', 'nonmovingparts' => 'Non-moving parts', 'wronglyraised' => 'Wrongly raised',
        'purchaseissue' => 'Purchase issue', 'wrongmaterialsent' => 'Wrong material sent', 'materialnotavailable' => 'Material not available', 'rtfilmnotreceived' => 'RT film not received',
        'qualityissue' => 'Quality issue',
    ],
];

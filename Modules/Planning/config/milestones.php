<?php

/*
| Manufacturing schedule milestones (desktop crandorderentryplan "Manufacturing Schedule",
| saved in PlnManufacturingSchedule). Each code is a column of the Excel sheet and holds a
| number of days. A main milestone (MS-1 ... MS-6) uses its own days when filled,
| otherwise the sum of its direct sub-milestones ('sum').
|
| code => [label, legacy PlnManufacturingSchedule column, sum of]
*/
return [
    'MS-1' => ['Spec release', 'MS1', ['MS-1.1']],
    'MS-1.1' => ['Contract review to spec release', 'CRtoSpecRel'],
    'MS-2' => ['BOM release', 'MS2', ['MS-2.1', 'MS-2.2']],
    'MS-2.1' => ['BOM preparation and release', 'BOMPrepAndRel'],
    'MS-2.2' => ['DO verification and release', 'DOVerifAndRel'],
    'MS-3' => ['Purchase order placement', 'MS3', ['MS-3.1']],
    'MS-3.1' => ['PR to purchase order', 'PRtoEDOrder'],
    'MS-4' => ['Material receipt (to kit issue)', 'MatlReceiptMS4', ['MS-4.1', 'MS-4.2']],
    'MS-4.1' => ['Purchase orders', null],
    'MS-4.1.1' => ['PO placements', 'POPlacements'],
    'MS-4.2' => ['Material receipt lead days', 'MatlReceiptLeadDays'],
    'MS-4.2.1' => ['Procurement of body', 'Procurementofbody'],
    'MS-4.2.1.1' => ['Body raw material', 'BodyRM'],
    'MS-4.2.1.2' => ['Body machining', 'BodyMC'],
    'MS-4.2.1.3' => ['Body special process', 'Bodyspl'],
    'MS-4.2.2' => ['Procurement of bonnet', 'Procurementofbonnet'],
    'MS-4.2.2.1' => ['Bonnet raw material', 'BonnetRM'],
    'MS-4.2.2.2' => ['Bonnet machining', 'BonnetMC'],
    'MS-4.2.2.3' => ['Bonnet special process', 'Bonnetspl'],
    'MS-4.2.3' => ['Trim receipts', 'TrimReceipts'],
    'MS-4.2.3.1' => ['Seat', 'Seat'],
    'MS-4.2.3.2' => ['Plug', 'Plug'],
    'MS-4.2.3.3' => ['Cage', 'Cage'],
    'MS-4.2.3.4' => ['Stem', 'Stem'],
    'MS-4.2.4' => ['Actuator', 'Actuator'],
    'MS-4.2.4.1' => ['Actuator parts', 'Actparts'],
    'MS-4.2.4.2' => ['Actuator assembly', 'ActAssy'],
    'MS-4.2.5' => ['Accessories and fitting receipts', 'AccAndFittingReceipts'],
    'MS-4.2.5.1' => ['Positioner', 'Positioner'],
    'MS-4.2.5.2' => ['AFR', 'AFR'],
    'MS-4.2.5.3' => ['Solenoid valve', 'Solenoidvalve'],
    'MS-5' => ['Production (PPC)', 'PPCMS5', ['MS-5.1', 'MS-5.2', 'MS-5.3', 'MS-5.4', 'MS-5.5']],
    'MS-5.1' => ['Hydro test', 'HydroTest'],
    'MS-5.2' => ['Shot blasting', 'Shotblasting'],
    'MS-5.3' => ['Valve sub-assembly', 'Valvesubassembly'],
    'MS-5.4' => ['Final painting', 'Finalpainting'],
    'MS-5.5' => ['Accessories mounting', 'Accessoriesmounting'],
    'MS-6' => ['Packing and shipment', 'ShipmentMS6', ['MS-6.1', 'MS-6.2']],
    'MS-6.1' => ['Production release and packing', 'ProdRelPacking'],
    'MS-6.2' => ['Shipment', 'Shipment'],
];

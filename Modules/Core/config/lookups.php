<?php

/*
| Simple lookup lists, all stored in the lookup_values table and edited on one
| screen. legacy_table is the SQL Server table the values come from; each value
| keeps its old numeric id (legacy_id) because work orders and contract reviews
| store that number.
|
| 'fields' adds extra columns kept in lookup_values.meta (e.g. exchange rate).
| Only lists defined here can be viewed or edited.
*/

return [
    // ---- Shared commercial masters
    'currency' => ['label' => 'Currency', 'group' => 'Commercial', 'legacy_table' => 'CurrencyMaster',
        'fields' => ['code' => 'Currency code', 'sales_rate' => 'Sales exchange rate']],
    'price_basis' => ['label' => 'Price basis / delivery terms', 'group' => 'Commercial', 'legacy_table' => 'PBNDelT'],
    'payment_terms' => ['label' => 'Payment terms', 'group' => 'Commercial', 'legacy_table' => 'payterms'],
    'country' => ['label' => 'Country', 'group' => 'Commercial', 'legacy_table' => 'Country'],
    'sales_region' => ['label' => 'Sales region', 'group' => 'Commercial', 'legacy_table' => 'Woregion'],
    'industry' => ['label' => 'Industry', 'group' => 'Commercial', 'legacy_table' => 'Industrymaster'],
    'market_segment' => ['label' => 'Market segment', 'group' => 'Commercial', 'legacy_table' => 'MarketSegment'],
    'misc_expense' => ['label' => 'Miscellaneous expenses', 'group' => 'Commercial', 'legacy_table' => 'miscexpen'],
    'payment_risk' => ['label' => 'Payment risk', 'group' => 'Commercial', 'legacy_table' => 'PaymentRiskMaster'],
    'milestone_payment' => ['label' => 'Milestone payment type', 'group' => 'Commercial', 'legacy_table' => 'MilestonePayMaster'],
    'milestone_credit_term' => ['label' => 'Milestone credit term', 'group' => 'Commercial', 'legacy_table' => 'MilestonePayCreditTermMaster'],
    'retention_payment' => ['label' => 'Retention payment', 'group' => 'Commercial', 'legacy_table' => 'WORetentionPayment'],

    'tax' => ['label' => 'Tax', 'group' => 'Commercial', 'legacy_table' => 'TaxMaster'],

    // ---- Quote master (CR Rev 4.4, 2.1.3: dropdowns of Quote Customer and Quote Register)
    'quote_customer_category' => ['label' => 'Quote customer category', 'group' => 'Quote Master', 'legacy_table' => 'QuoteCustomerType (category)'],
    'quote_customer_type' => ['label' => 'Quote customer type', 'group' => 'Quote Master', 'legacy_table' => 'QuoteCustomerType',
        'fields' => ['code' => 'Code for customer number (e.g. L1)', 'category' => 'Category id']],
    'quote_trade_type' => ['label' => 'Export / domestic', 'group' => 'Quote Master', 'legacy_table' => 'QuoteExportDomestic'],
    'quote_geo_location' => ['label' => 'Geographic location', 'group' => 'Quote Master', 'legacy_table' => 'QuoteGeographicLocation'],
    'quote_type' => ['label' => 'Proposal / quote type', 'group' => 'Quote Master', 'legacy_table' => 'QuoteType'],
    'quote_mode_of_enquiry' => ['label' => 'Mode of enquiry', 'group' => 'Quote Master', 'legacy_table' => 'QuoteModeOfEnquiry'],
    'quote_order_type' => ['label' => 'Type of order (enquiry type)', 'group' => 'Quote Master', 'legacy_table' => 'QuoteTypeOfOrder'],
    'quote_yes_no' => ['label' => 'Yes / No', 'group' => 'Quote Master', 'legacy_table' => 'QuoteRegisterYesorNo'],
    'quote_yes_no_tba' => ['label' => 'Yes / No / TBA', 'group' => 'Quote Master', 'legacy_table' => 'QuoteRegisterYesorNoTBA'],
    'quote_submission_type' => ['label' => 'Submission type', 'group' => 'Quote Master', 'legacy_table' => 'QuoteSubmissionType'],
    'quote_status' => ['label' => 'Enquiry status', 'group' => 'Quote Master', 'legacy_table' => 'QuoteRegisterNewQuoteStatus'],
    'quote_lost_reason' => ['label' => 'Order lost / delay reason', 'group' => 'Quote Master', 'legacy_table' => 'QuoteRegisterOrderLostReason'],
    'quote_payment_terms' => ['label' => 'Quote payment terms', 'group' => 'Quote Master', 'legacy_table' => 'QPaymentTerms', 'fields' => ['code' => 'Code']],
    'quote_series' => ['label' => 'Valve series', 'group' => 'Quote Master', 'legacy_table' => 'QuoteRegisterseries (Series)', 'fields' => ['code' => 'Series code']],

    // ---- Order acknowledgement (CR Rev 4.4, 2.3)
    'wo_type' => ['label' => 'Work order type', 'group' => 'Order Acknowledgement', 'legacy_table' => 'salesOrderType',
        'fields' => ['code' => 'Code in WO number (e.g. VD)', 'service' => 'Service order? (Y/N)']],
    'oa_item_desc' => ['label' => 'Item description', 'group' => 'Order Acknowledgement', 'legacy_table' => 'Woack.Itemdesc'],

    // ---- Contract review lookups
    'croe_design_std' => ['label' => 'Design standards', 'group' => 'Contract Review', 'legacy_table' => 'CROEDesignStdMaster'],
    'croe_end_con_std' => ['label' => 'End connection standards', 'group' => 'Contract Review', 'legacy_table' => 'CROEndConStdMaster'],
    'croe_f2f_std' => ['label' => 'Face-to-face standards', 'group' => 'Contract Review', 'legacy_table' => 'CROEFtoFStdMaster'],
    'croe_dev_category' => ['label' => 'Deviation categories', 'group' => 'Contract Review', 'legacy_table' => 'CROEDevCategoryMaster'],
    'croe_doc_desc' => ['label' => 'Document descriptions', 'group' => 'Contract Review', 'legacy_table' => 'CROEDocDescMaster'],
    'croe_doc_originator' => ['label' => 'Document originators', 'group' => 'Contract Review', 'legacy_table' => 'CROEDocOriginatorMaster'],
    'croe_views' => ['label' => 'GAD view options', 'group' => 'Contract Review', 'legacy_table' => 'CROEViewsMaster'],
    'croe_product_category' => ['label' => 'Product category', 'group' => 'Contract Review', 'legacy_table' => 'CROEProductCategoryMaster'],
    'croe_trans_category' => ['label' => 'Transaction category', 'group' => 'Contract Review', 'legacy_table' => 'CROETransCategoryMaster'],
    'croe_trans_type' => ['label' => 'Transaction type', 'group' => 'Contract Review', 'legacy_table' => 'CROETransTypeMaster'],
    'croe_other_charges' => ['label' => 'Other charge types', 'group' => 'Contract Review', 'legacy_table' => 'CROEOtherChargesMaster'],
    'croe_credit_block' => ['label' => 'Credit block reasons', 'group' => 'Contract Review', 'legacy_table' => 'CROECreditBlockMaster'],
    'croe_legalisation' => ['label' => 'Legalisation options', 'group' => 'Contract Review', 'legacy_table' => 'CROELegalisationMaster'],
    'croe_order_intake_acc' => ['label' => 'Order intake accounts', 'group' => 'Contract Review', 'legacy_table' => 'CROEOrderIntakeAccMaster'],
    'croe_requirement' => ['label' => 'Requirement options', 'group' => 'Contract Review', 'legacy_table' => 'CROEReqMaster'],
    'croe_engineers' => ['label' => 'Engineers', 'group' => 'Contract Review', 'legacy_table' => 'CROEngineersMaster'],
    'croe_other_engineers' => ['label' => 'Other engineer names', 'group' => 'Contract Review', 'legacy_table' => 'CROEOtherEngrNameMaster'],
    'croe_nonstd_deviation' => ['label' => 'Non-standard / unstated deviations', 'group' => 'Contract Review', 'legacy_table' => 'Nonstdunstatdev'],

    // ---- Contract review checklist answers
    'cr_applicable' => ['label' => 'Applicable / not applicable', 'group' => 'CR Checklist', 'legacy_table' => 'CRNewApplicableNotapplicable'],
    'cr_app_specify' => ['label' => 'Applicable with specification', 'group' => 'CR Checklist', 'legacy_table' => 'CRNewAppSpecify'],
    'cr_valve_type' => ['label' => 'Valve type', 'group' => 'CR Checklist', 'legacy_table' => 'CRNewValveType'],
    'cr_valve_style' => ['label' => 'Valve style', 'group' => 'CR Checklist', 'legacy_table' => 'CRNewValveStyle'],
    'cr_warranty' => ['label' => 'Warranty period', 'group' => 'CR Checklist', 'legacy_table' => 'CRNewWarranty'],
    'cr_packing_preservation' => ['label' => 'Packing and preservation', 'group' => 'CR Checklist', 'legacy_table' => 'CRNewPackingPreservation'],

    // ---- Assembly
    'aan_delay_reason' => ['label' => 'AIR delay reason', 'group' => 'Assembly', 'legacy_table' => 'AANdelayreason'],
    'valve_primer' => ['label' => 'Valve primer', 'group' => 'Assembly', 'legacy_table' => 'Valveprimemaster'],
];

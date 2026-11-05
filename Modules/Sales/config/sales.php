<?php

/*
| App Engg & Contracts settings, following "CR - Rev 4.4" (Chapter 2, Contract Review).
*/
return [

    /*
    | Numbering
    |  quote_customer : <customer type code>-<4 digits>       e.g. L1-0001   (2.1.1)
    |  quote          : Q + YY + 5-digit running number       e.g. Q2600001  (2.2)
    |  work_order     : YY + 4-digit running number + WO type e.g. 260001VD  (2.3)
    | Running numbers restart every year (quote, work order) and never repeat.
    */
    'numbering' => [
        'quote' => ['prefix' => 'Q{yy}', 'padding' => 5],
        'work_order' => ['padding' => 4],
        'quote_customer' => ['padding' => 4],
    ],

    // Days between enquiry receipt and the default "due date for submission" (2.2).
    'quote_due_days' => 2,

    // Highlight new work orders in red on the CR list when the OA is this many days old (2.4).
    'cr_new_alert_days' => 2,

    // Days allowed for approval after CR complete; red when due within 1 day (2.4, approval).
    'cr_approval_days' => 2,

    // Certifications on the quote (Quoteregister bit columns).
    'quote_certifications' => [
        'customer_document' => 'Customer document', 'md' => 'MD', 'ped' => 'PED', 'ibr' => 'IBR', 'atex' => 'ATEX',
        'crn' => 'CRN', 'scomet' => 'SCOMET', 'legalization' => 'Legalization', 'cutr' => 'CU-TR', 'sil' => 'SIL',
        'api_monogram' => 'API monogram', 'ct1' => 'CT-1', 'pac' => 'PAC', 'eu' => 'EU', 'export_license' => 'Export licence',
        'na' => 'Not applicable',
    ],

    // Legal requirement flags on the contract review (CROELegal).
    'legal_flags' => [
        'ibr' => 'IBR', 'ped' => 'PED', 'atex' => 'ATEX', 'md' => 'MD', 'api6a' => 'API 6A', 'sil' => 'SIL',
        'kosha' => 'KOSHA', 'scomet' => 'SCOMET', 'na' => 'Not applicable',
    ],

    /*
    | Contract review sections. Each has a "modified in this issue" box (CROECaption);
    | a draft save checks only the ticked sections, and on approval the ticked codes
    | are recorded as the changed clauses of the issue (CROERevHis.DocNoClauseNo).
    | Codes follow CROECaption; the section each code covers should be confirmed
    | with the Application Engineering team.
    */
    'cr_sections' => [
        '1a' => 'Serial numbers & technical details',
        '1b' => 'Design standards',
        '1c' => 'Non-standard requirements',
        '1d' => 'Deviations',
        '1e' => 'Unstated requirements',
        '1f' => 'GAD & customer supplied parts',
        '2a' => 'Legal requirements',
        '2b' => 'Legalisation',
        '3a' => 'Contractual delivery dates (CDD)',
        '4a' => 'Commercial terms - LD',
        '4aCT' => 'Payment mode & terms',
        '4b' => 'Shipping',
        '4bST' => 'Shipping terms & pricing',
        'BIS' => 'Communication (bill / ship / sold to)',
    ],

    'uoms' => ['NOS', 'SET', 'LOT', 'MTR', 'KG'],

    // E-mail the engineering team when a contract review is approved (comma separated).
    'cr_release_notify' => array_filter(array_map('trim', explode(',', (string) env('FCC_CR_RELEASE_NOTIFY', '')))),

];

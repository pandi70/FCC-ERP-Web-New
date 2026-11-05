<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App Engg & Contracts, following "CR - Rev 4.4" chapter 2.
 *
 * Columns named *_id without a foreign key hold the legacy id of a value in
 * lookup_values (list named in the comment), the same numbers the desktop ERP stores.
 * Legacy table names are given for each table to help data import.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- 2.1.1 Quote customer (QuoteCustomerMaster / QuoteCustomerDetails)
        Schema::create('quote_customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();                       // L1-0001
            $table->string('name', 100);
            $table->string('location', 60);
            $table->unsignedInteger('category_id');                     // lookup: quote_customer_category
            $table->unsignedInteger('customer_type_id');                // lookup: quote_customer_type
            $table->unsignedInteger('trade_type_id')->nullable();       // lookup: quote_trade_type
            $table->unsignedInteger('industry_id')->nullable();         // lookup: industry
            $table->unsignedInteger('geo_location_id')->nullable();     // lookup: quote_geo_location
            $table->boolean('is_active')->default(true);
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete(); // once registered as customer master
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['name', 'location']);
        });

        Schema::create('quote_customer_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_customer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('designation', 60)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('function', 60)->nullable();
            $table->timestamps();
        });

        // ---- 2.2 Quote register (Quoteregister, Draft_submit = draft flag)
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('quote_no', 12)->nullable()->unique();       // given on confirmed save: Q2600001
            $table->boolean('is_draft')->default(true);

            // General tab
            $table->unsignedInteger('proposal_type_id')->nullable();    // lookup: quote_type
            $table->foreignId('customer_id')->nullable()->constrained('quote_customers');
            $table->boolean('epc_tba')->default(false);
            $table->boolean('epc_na')->default(false);
            $table->foreignId('epc_id')->nullable()->constrained('quote_customers');
            $table->boolean('end_user_tba')->default(false);
            $table->foreignId('end_user_id')->nullable()->constrained('quote_customers');
            $table->string('project', 150)->nullable();
            $table->unsignedInteger('industry_id')->nullable();         // lookup: industry
            $table->unsignedInteger('trade_type_id')->nullable();       // lookup: quote_trade_type
            $table->unsignedInteger('enquiry_type_id')->nullable();     // lookup: quote_order_type
            $table->foreignId('application_engineer_id')->nullable()->constrained('users');
            $table->foreignId('team_leader_id')->nullable()->constrained('users');
            $table->foreignId('external_sales_id')->nullable()->constrained('users');
            $table->string('customer_enquiry_ref', 90)->nullable();
            $table->unsignedInteger('mode_of_enquiry_id')->nullable();  // lookup: quote_mode_of_enquiry
            $table->date('enquiry_date')->nullable();
            $table->date('enquiry_receipt_date')->nullable();
            $table->date('due_date')->nullable();
            $table->unsignedInteger('submission_type_id')->nullable();  // lookup: quote_submission_type
            $table->date('submission_date')->nullable();
            $table->unsignedSmallInteger('days_overdue')->default(0);
            $table->unsignedInteger('delay_reason_id')->nullable();     // lookup: quote_lost_reason
            $table->unsignedInteger('enquiry_status_id')->nullable();   // lookup: quote_status
            $table->string('explanation', 255)->nullable();
            $table->string('order_lost_analysis', 255)->nullable();
            $table->unsignedInteger('order_expected_id')->nullable();   // lookup: quote_yes_no_tba
            $table->unsignedTinyInteger('winning_probability')->nullable();
            $table->string('winning_probability_text', 255)->nullable();
            $table->string('opportunities', 255)->nullable();
            $table->string('risk_assessment', 255)->nullable();
            $table->string('notes', 255)->nullable();
            $table->date('expected_order_date')->nullable();
            $table->unsignedSmallInteger('expected_delivery_weeks')->nullable();
            $table->date('expected_shipment_date')->nullable();
            $table->unsignedInteger('emd_applicable_id')->nullable();   // lookup: quote_yes_no

            // Product tab
            $table->unsignedSmallInteger('valve_line_items')->default(0);
            $table->unsignedSmallInteger('spare_line_items')->default(0);
            $table->unsignedInteger('valve_qty')->default(0);
            $table->unsignedInteger('spare_qty')->default(0);
            $table->unsignedInteger('new_design_id')->nullable();       // lookup: quote_yes_no
            $table->unsignedInteger('npd_requirement_id')->nullable();  // lookup: quote_yes_no
            $table->date('npd_due_date')->nullable();
            $table->unsignedInteger('ga_drawing_id')->nullable();       // lookup: quote_yes_no_tba
            $table->unsignedInteger('currency_id')->nullable();         // lookup: currency
            $table->decimal('total_value', 15, 3)->default(0);
            $table->decimal('exchange_factor', 10, 4)->default(1);
            $table->decimal('expected_margin_pct', 5, 2)->nullable();
            $table->json('certifications')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['unit', 'is_draft']);
        });

        Schema::create('quote_payment_terms', function (Blueprint $table) {   // QuoteRegisterpayterms
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('payment_term_id');                 // lookup: quote_payment_terms
            $table->decimal('percent', 5, 2);
            $table->timestamps();
        });

        Schema::create('quote_series_quantities', function (Blueprint $table) { // QuoteRegisterseries
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('series_id');                       // lookup: quote_series
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });

        Schema::create('quote_revisions', function (Blueprint $table) {       // QuoteRegisterRevision
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('revision_no');
            $table->date('revision_date');
            $table->string('description', 255);
            $table->json('snapshot')->nullable();                       // quote as it was before this revision
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['quote_id', 'revision_no']);
        });

        // ---- 2.3 Order acknowledgement = work order creation (Woack + WOMaster)
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('wo_no', 12)->unique();                      // YY + 4 digits + WO type: 260001VD
            $table->unsignedInteger('wo_type_id');                      // lookup: wo_type
            $table->date('wo_date');
            $table->unsignedTinyInteger('issue_no')->default(1);        // OA issue
            $table->date('issue_date');
            $table->foreignId('quote_id')->nullable()->constrained('quotes');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('end_user_id')->nullable()->constrained('customers');
            $table->string('project', 150)->nullable();
            $table->unsignedInteger('region_id')->nullable();           // lookup: sales_region (Woregion)
            $table->unsignedInteger('item_desc_id')->nullable();        // lookup: oa_item_desc
            $table->string('loi_no', 50);
            $table->date('loi_date')->nullable();
            $table->string('customer_po_no', 50);
            $table->date('customer_po_date');
            $table->date('po_receipt_date');
            $table->date('customer_delivery_date')->nullable();
            $table->unsignedInteger('currency_id');                     // lookup: currency
            $table->decimal('exchange_factor', 10, 4)->default(1);
            $table->unsignedInteger('valve_qty')->default(0);
            $table->unsignedInteger('spare_qty')->default(0);
            $table->decimal('total_value', 15, 2)->default(0);
            $table->unsignedInteger('industry_id')->nullable();         // lookup: industry
            $table->unsignedInteger('market_segment_id')->nullable();   // lookup: market_segment
            // Team (Woack *empcode columns)
            $table->foreignId('app_engineer_id')->nullable()->constrained('users');
            $table->foreignId('contract_engineer_id')->nullable()->constrained('users');
            $table->foreignId('project_engineer_id')->nullable()->constrained('users');
            $table->foreignId('som_id')->nullable()->constrained('users');
            $table->foreignId('inspection_engineer_id')->nullable()->constrained('users');
            $table->foreignId('external_sales_id')->nullable()->constrained('users');
            $table->foreignId('sales_director_id')->nullable()->constrained('users');
            // Classification
            $table->string('inter_company', 4)->nullable();
            $table->unsignedInteger('transaction_category_id')->nullable(); // lookup: croe_trans_category
            $table->unsignedInteger('transaction_type_id')->nullable();     // lookup: croe_trans_type
            $table->unsignedInteger('order_intake_account_id')->nullable(); // lookup: croe_order_intake_acc
            $table->string('crm_reference', 25)->nullable();
            // Service orders (only for service WO types)
            $table->boolean('service_inhouse')->nullable();             // true = in-house, false = site
            $table->boolean('service_supplied_by_fcc')->nullable();     // true = FCC, false = others
            $table->boolean('service_bom_required')->nullable();
            $table->boolean('scrap_order')->default(false);             // scrap invoice order
            $table->string('kind_attention', 100)->nullable();
            $table->text('oa_remarks')->nullable();
            $table->string('status', 12)->default('open');              // open | closed | cancelled
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['unit', 'status']);
        });

        Schema::create('work_order_po_history', function (Blueprint $table) { // WOCustPOHistory
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->string('po_no', 50);
            $table->date('po_date')->nullable();
            $table->date('po_receipt_date')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('quotes', function (Blueprint $table) {
            $table->foreignId('work_order_id')->nullable()->after('certifications')->constrained('work_orders')->nullOnDelete();
        });

        // ---- 2.4 Contract review (CROENew, CROELegal, CROELDClause, CROERevHis ...)
        Schema::create('contract_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('stage', 12)->default('new');                // new | draft | completed | approved
            $table->boolean('rework')->default(false);
            $table->string('rework_reason', 255)->nullable();
            $table->unsignedSmallInteger('issue_no')->default(0);       // last approved issue
            $table->date('cr_date');
            $table->json('changed_sections')->nullable();               // CROECaption ticks for this issue

            // GAD (CROEGADInfo)
            $table->string('gad_template', 10)->nullable();             // fcc | customer
            $table->unsignedInteger('gad_views_id')->nullable();        // lookup: croe_views
            // Legal (CROELegal)
            $table->json('legal_flags')->nullable();
            $table->unsignedInteger('legalisation_id')->nullable();     // lookup: croe_legalisation
            $table->text('legal_notes')->nullable();
            // LD clause (CROELDClause), percentages
            $table->decimal('ld_supply_limit', 5, 2)->nullable();
            $table->decimal('ld_doc_limit', 5, 2)->nullable();
            $table->decimal('ld_supply_undelivered', 5, 2)->nullable();
            $table->decimal('ld_supply_full_order', 5, 2)->nullable();
            $table->decimal('ld_doc_undelivered', 5, 2)->nullable();
            $table->decimal('ld_doc_full_order', 5, 2)->nullable();
            // Payment mode & terms (CROENew)
            $table->unsignedInteger('payment_terms_id')->nullable();    // lookup: payment_terms
            $table->unsignedInteger('credit_terms_id')->nullable();     // lookup: cr_applicable
            $table->unsignedInteger('payment_risk_id')->nullable();     // lookup: payment_risk
            $table->unsignedInteger('credit_block_id')->nullable();     // lookup: croe_credit_block
            $table->unsignedInteger('retention_payment_id')->nullable(); // lookup: retention_payment
            $table->unsignedInteger('warranty_id')->nullable();         // lookup: cr_warranty
            $table->unsignedInteger('advance_bg_id')->nullable();       // lookup: cr_app_specify
            $table->date('advance_bg_expiry')->nullable();
            $table->unsignedInteger('performance_bg_id')->nullable();   // lookup: cr_app_specify
            $table->date('performance_bg_expiry')->nullable();
            $table->unsignedInteger('cpbg_id')->nullable();             // lookup: cr_app_specify
            $table->date('cpbg_expiry')->nullable();
            // Shipping terms (WOMaster + CROENew)
            $table->unsignedInteger('price_basis_id')->nullable();      // lookup: price_basis
            $table->string('price_basis_location', 50)->nullable();
            $table->unsignedInteger('delivery_terms_id')->nullable();   // lookup: price_basis
            $table->string('delivery_terms_location', 50)->nullable();
            $table->unsignedInteger('packing_forwarding_id')->nullable(); // lookup: misc_expense
            $table->decimal('packing_forwarding_value', 12, 2)->nullable();
            $table->unsignedInteger('insurance_id')->nullable();        // lookup: misc_expense
            $table->unsignedInteger('freight_id')->nullable();          // lookup: misc_expense
            $table->decimal('freight_value', 12, 2)->nullable();
            $table->string('freight_forwarder', 60)->nullable();
            $table->string('final_destination', 60)->nullable();
            $table->string('port_of_discharge', 60)->nullable();
            $table->unsignedInteger('partial_shipment_id')->nullable(); // lookup: cr_applicable
            $table->unsignedTinyInteger('no_of_shipments')->nullable();
            $table->unsignedInteger('shipping_invoice_id')->nullable(); // lookup: cr_applicable
            $table->unsignedInteger('cert_of_origin_id')->nullable();   // lookup: cr_applicable
            $table->unsignedInteger('collection_note_id')->nullable();  // lookup: cr_applicable
            $table->unsignedInteger('delivery_note_pod_id')->nullable(); // lookup: cr_applicable
            $table->unsignedInteger('packing_preservation_id')->nullable(); // lookup: cr_packing_preservation
            $table->unsignedInteger('fumigation_id')->nullable();       // lookup: cr_applicable
            $table->unsignedInteger('made_in_india_id')->nullable();    // lookup: cr_applicable
            $table->unsignedInteger('commissioning_spares_id')->nullable(); // lookup: cr_applicable
            $table->unsignedInteger('installation_supervision_id')->nullable(); // lookup: cr_applicable
            $table->unsignedInteger('site_location_id')->nullable();    // lookup: country
            $table->foreignId('notify_party_id')->nullable()->constrained('customers');
            $table->foreignId('agent_id')->nullable()->constrained('customers');
            // Communication
            $table->foreignId('bill_to_id')->nullable()->constrained('customers');
            $table->string('bill_to_attention', 100)->nullable();
            $table->foreignId('sold_to_id')->nullable()->constrained('customers');
            $table->string('sold_to_attention', 100)->nullable();
            $table->text('commercial_notes')->nullable();
            $table->text('shipping_notes')->nullable();

            // Workflow
            $table->foreignId('completed_by')->nullable()->constrained('users');
            $table->timestamp('completed_at')->nullable();
            $table->string('completion_remarks', 255)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Serial numbers (WoDetails + WOAddDetails pricing)
        Schema::create('work_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('item_no');                    // "sheet no" yyy
            $table->unsignedSmallInteger('unit_no')->nullable();        // zzz for valves (one serial per valve)
            $table->string('serial_no', 24)->unique();
            $table->string('kind', 8);                                  // valve | spare | service
            $table->string('tag_no', 60)->nullable();
            $table->string('part_no', 35)->nullable();                  // spares
            $table->string('description', 150);
            $table->string('valve_size', 10)->nullable();
            $table->string('rating', 10)->nullable();
            $table->string('model', 20)->nullable();
            $table->string('body_material', 40)->nullable();
            $table->string('trim_material', 40)->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('uom', 8)->default('NOS');
            $table->boolean('csp')->default(false);
            $table->unsignedInteger('product_category_id')->nullable(); // lookup: croe_product_category
            $table->string('po_sl_no', 20)->nullable();
            // Pricing (WOAddDetails)
            $table->decimal('lp_total', 14, 2)->nullable();
            $table->decimal('lp_factor', 8, 4)->nullable();
            $table->decimal('discount_from_lp', 6, 2)->nullable();
            $table->decimal('markup_bo_pct', 6, 2)->nullable();
            $table->decimal('markup_mfg_pct', 6, 2)->nullable();
            $table->decimal('agency_commission_pct', 5, 2)->nullable();
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->string('ship_to_code', 1)->nullable();              // A-D (CROEShipToAddress)
            // Dates
            $table->date('requested_delivery_date')->nullable();
            $table->date('ack_delivery_date')->nullable();
            $table->date('cdd')->nullable();                            // contractual delivery date
            $table->date('exworks_date')->nullable();
            $table->unsignedSmallInteger('rel_cr_issue')->nullable();   // CR issue that released this serial
            $table->timestamps();
            $table->index(['work_order_id', 'item_no']);
        });

        Schema::create('contract_review_design_stds', function (Blueprint $table) { // CROEDesignStd
            $table->id();
            $table->foreignId('contract_review_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('valve_style_id');                  // lookup: cr_valve_style
            $table->unsignedInteger('design_std_id')->nullable();       // lookup: croe_design_std
            $table->unsignedInteger('end_con_std_id')->nullable();      // lookup: croe_end_con_std
            $table->unsignedInteger('f2f_std_id')->nullable();          // lookup: croe_f2f_std
            $table->timestamps();
        });

        // Non-standard requirements, deviations, unstated requirements (CROEDeviations)
        Schema::create('contract_review_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_review_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);                                 // non_standard | deviation | unstated
            $table->unsignedInteger('category_id')->nullable();         // lookup: croe_dev_category
            $table->string('description', 255);
            $table->timestamps();
        });

        Schema::create('contract_review_csp', function (Blueprint $table) {  // WorkorderCSP
            $table->id();
            $table->foreignId('contract_review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_order_line_id')->constrained()->cascadeOnDelete();
            $table->string('part_no', 35);
            $table->decimal('quantity', 10, 2);
            $table->decimal('estimated_cost', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('contract_review_legal_items', function (Blueprint $table) { // legal requirements / documents
            $table->id();
            $table->foreignId('contract_review_id')->constrained()->cascadeOnDelete();
            $table->string('clause', 60)->nullable();
            $table->string('requirement', 255);
            $table->string('document_ref', 60)->nullable();
            $table->timestamps();
        });

        Schema::create('contract_review_milestones', function (Blueprint $table) { // CROEMPDetails
            $table->id();
            $table->foreignId('contract_review_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('milestone_id');                    // lookup: milestone_payment
            $table->unsignedInteger('credit_term_id')->nullable();      // lookup: milestone_credit_term
            $table->decimal('percent', 6, 3);
            $table->date('expected_proforma_date')->nullable();
            $table->date('expected_collection_date')->nullable();
            $table->timestamps();
        });

        Schema::create('contract_review_charges', function (Blueprint $table) { // WOMaster OtherCharges 0-2
            $table->id();
            $table->foreignId('contract_review_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('charge_id');                       // lookup: croe_other_charges
            $table->string('description', 60)->nullable();
            $table->decimal('value', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('contract_review_ship_to', function (Blueprint $table) { // CROEShipToAddress (A-D)
            $table->id();
            $table->foreignId('contract_review_id')->constrained()->cascadeOnDelete();
            $table->string('code', 1);
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->text('address')->nullable();
            $table->string('attention', 100)->nullable();
            $table->timestamps();
            $table->unique(['contract_review_id', 'code']);
        });

        Schema::create('contract_review_documents', function (Blueprint $table) { // CROEDocControl
            $table->id();
            $table->foreignId('contract_review_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('doc_desc_id')->nullable();         // lookup: croe_doc_desc
            $table->unsignedInteger('originator_id')->nullable();       // lookup: croe_doc_originator
            $table->string('doc_ref_no', 40);
            $table->unsignedTinyInteger('issue_no')->default(0);
            $table->date('issue_date')->nullable();
            $table->string('customer_level', 10)->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('rel_cr_issue')->nullable();
            $table->timestamps();
        });

        Schema::create('contract_review_revisions', function (Blueprint $table) { // CROERevHis
            $table->id();
            $table->foreignId('contract_review_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('issue_no');
            $table->date('issue_date');
            $table->string('description', 255);
            $table->string('clauses', 100);                             // "New" or changed section codes
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('approved_at');
            $table->json('snapshot');                                   // everything approved in this issue
            $table->timestamps();
            $table->unique(['contract_review_id', 'issue_no']);
        });
    }

    public function down(): void
    {
        Schema::table('quotes', fn (Blueprint $table) => $table->dropConstrainedForeignId('work_order_id'));
        foreach (['contract_review_revisions', 'contract_review_documents', 'contract_review_ship_to', 'contract_review_charges',
            'contract_review_milestones', 'contract_review_legal_items', 'contract_review_csp', 'contract_review_requirements',
            'contract_review_design_stds', 'work_order_lines', 'contract_reviews', 'work_order_po_history', 'work_orders',
            'quote_revisions', 'quote_series_quantities', 'quote_payment_terms', 'quotes', 'quote_customer_contacts', 'quote_customers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

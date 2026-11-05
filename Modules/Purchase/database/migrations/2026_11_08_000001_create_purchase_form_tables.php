<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| The other desktop Purchase forms. Old table noted for each.
*/
return new class extends Migration
{
    public function up(): void
    {
        // ---- Masters (desktop "Masters Table", PurchaseMaster)
        Schema::create('pur_part_groups', function (Blueprint $table) {          // Part_Group_category
            $table->id();
            $table->string('code', 4)->unique();
            $table->string('description', 70);
            $table->string('part_category', 4)->nullable();
            $table->string('plan_category', 20)->nullable();
            $table->boolean('critical_part')->default(false);
            $table->boolean('outsourced')->default(false);             // Outsourcedactivity_process
            $table->timestamps();
        });
        Schema::create('pur_part_sub_groups', function (Blueprint $table) {      // Part_Sub_Group_category
            $table->id();
            $table->string('group_code', 4);
            $table->string('code', 4);
            $table->string('description', 70);
            $table->boolean('criticality')->default(false);
            $table->boolean('rm_category')->default(false);
            $table->timestamps();
            $table->unique(['group_code', 'code']);
        });
        Schema::create('pur_natures', function (Blueprint $table) {              // GRNNatureofpurchase
            $table->id();
            $table->string('code', 4)->unique();
            $table->string('description', 40);
            $table->boolean('capital')->default(false);                 // Capital_revenue
            $table->json('po_kinds')->nullable();                       // inventory, subcontract, import, miscellaneous, merchant, csp ...
            $table->unsignedTinyInteger('tds_pct')->nullable();
            $table->string('asset_expenses', 35)->nullable();
            $table->string('heading', 35)->nullable();
            $table->string('subheading', 35)->nullable();
            $table->unsignedSmallInteger('order_by')->nullable();
            $table->timestamps();
        });
        foreach (['pur_amend_reasons' => 35, 'pur_fail_reasons' => 40, 'pur_assessment_agendas' => 60] as $name => $len) { // Pur_AmendReasonMaster, Pur_Master_FailReason, Pur_Master_Assesmentagenda
            Schema::create($name, function (Blueprint $table) use ($len) {
                $table->id();
                $table->unsignedSmallInteger('code')->unique();
                $table->string('description', $len);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        Schema::create('pur_assessment_methods', function (Blueprint $table) {   // Pur_SupAssesmentmaster
            $table->id();
            $table->unsignedSmallInteger('code')->unique();
            $table->string('description', 40);
            $table->unsignedTinyInteger('assessment_type');             // 1 initial, 2 re-assessment, 3 scope addition
            $table->unsignedTinyInteger('criteria_ref')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('pur_misc_activities', function (Blueprint $table) {      // Miscelleneous_Activity
            $table->id();
            $table->string('code', 6)->unique();
            $table->string('description', 40);
            $table->string('nature_code', 4)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // ---- Part group assignment (Vendorgroupmaster; PartMaster.Part_Group_Code / Part_Sub_Group_Code)
        Schema::create('pur_supplier_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('pur_suppliers')->cascadeOnDelete();
            $table->string('group_code', 4);
            $table->string('sub_group_code', 4);
            $table->timestamps();
            $table->unique(['supplier_id', 'group_code', 'sub_group_code'], 'pur_supplier_groups_unique');
        });
        Schema::create('pur_part_code_groups', function (Blueprint $table) {
            $table->id();
            $table->string('part_code', 30)->unique();
            $table->string('group_code', 4)->nullable();
            $table->string('sub_group_code', 4)->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });

        // ---- Supplier OA / delivery date / critical PO (Pur_SupOAAck, POsupplierstatus, Pur_Expcriticalpo)
        Schema::table('pur_order_lines', function (Blueprint $table) {
            $table->date('oa_received_on')->nullable()->after('oa_date');
            $table->string('oa_entered_by', 20)->nullable();
            $table->json('supplier_date_history')->nullable();          // POSupplierDate0..3
            $table->string('date_entered_by', 20)->nullable();
            $table->date('date_entered_on')->nullable();
            $table->string('supplier_status', 60)->nullable();          // material status
            $table->string('delay_reason', 22)->nullable();             // reasonfordelay
            $table->string('lc_dap_ct3', 30)->nullable();
            $table->string('excess_remarks', 250)->nullable();
            $table->boolean('critical')->default(false);
        });
        Schema::table('pur_orders', function (Blueprint $table) {         // Pur_POAmendHistory
            $table->unsignedSmallInteger('amend_reason_code')->nullable()->after('amend_reason');
            $table->json('amend_flags')->nullable()->after('amend_reason_code');
        });

        // ---- MOQ / EOQ / ROL (LeadTime)
        Schema::create('pur_lead_times', function (Blueprint $table) {
            $table->id();
            $table->string('part_number', 60)->unique();
            $table->smallInteger('lead_days')->nullable();
            $table->smallInteger('user_lead_days')->nullable();
            $table->smallInteger('calc_lead_days')->nullable();
            $table->unsignedInteger('eoq')->nullable();                 // Economicorderquantity
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });

        // ---- Resource part mapping (Rescastpartmap)
        Schema::create('pur_resource_maps', function (Blueprint $table) {
            $table->id();
            $table->string('resource_part_code', 30);
            $table->string('component_part_code', 30);
            $table->string('created_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['resource_part_code', 'component_part_code'], 'pur_resource_maps_unique');
        });

        // ---- Supplier evaluation (Pur_supeval, Pur_Supevalscope, Pur_Supevalpoints)
        Schema::create('pur_evaluations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 12)->unique();                     // SE + year + 5 digits
            $table->foreignId('supplier_id')->constrained('pur_suppliers');
            $table->unsignedTinyInteger('assessment_type');             // 1 initial, 2 re-assessment, 3 scope addition
            $table->date('request_date');
            $table->boolean('critical')->default(false);
            $table->unsignedSmallInteger('method_requested')->nullable();
            $table->boolean('supply_chain_control')->default(false);    // Typeofextent
            $table->unsignedTinyInteger('status')->default(0);          // 0 pending, 1 approved, 2 rejected
            $table->date('status_date')->nullable();
            $table->unsignedSmallInteger('method')->nullable();
            $table->date('next_date')->nullable();
            $table->boolean('next_flag')->default(false);
            $table->string('remarks', 300)->nullable();
            $table->integer('frequency')->nullable();
            $table->string('po_no', 16)->nullable();
            $table->unsignedSmallInteger('agenda')->nullable();
            $table->unsignedTinyInteger('process_validation')->nullable(); // 1 applicable, 2 not applicable
            $table->string('purchase_by', 20)->nullable();
            $table->date('purchase_on')->nullable();
            $table->string('quality_by', 20)->nullable();
            $table->date('quality_on')->nullable();
            $table->timestamps();
        });
        Schema::create('pur_evaluation_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained('pur_evaluations')->cascadeOnDelete();
            $table->string('group_code', 4);
            $table->string('sub_group_code', 4);
            $table->unsignedTinyInteger('status')->default(0);
            $table->string('grn_no', 12)->nullable();
            $table->timestamps();
        });
        Schema::create('pur_evaluation_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained('pur_evaluations')->cascadeOnDelete();
            $table->unsignedSmallInteger('criteria');
            $table->unsignedTinyInteger('total_points')->nullable();
            $table->unsignedTinyInteger('min_points')->nullable();
            $table->unsignedTinyInteger('actual_points')->nullable();
            $table->string('grn_no', 12)->nullable();
            $table->boolean('document_ok')->default(false);
            $table->timestamps();
        });

        // ---- Advance payment (Pur_Advrequest, Pur_Advrequestaddpayment)
        Schema::create('pur_advance_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('number', 12)->unique();                     // AD + year + 5 digits
            $table->date('request_date');
            $table->string('po_no', 16);
            $table->decimal('basic_amount', 16, 2)->default(0);
            $table->decimal('other_amount', 16, 2)->default(0);
            $table->decimal('tax_amount', 16, 2)->default(0);
            $table->decimal('advance_amount', 16, 2);
            $table->string('proforma_no', 30)->nullable();
            $table->date('proforma_date')->nullable();
            $table->string('requested_by', 20)->nullable();
            $table->string('remarks', 100)->nullable();
            $table->unsignedTinyInteger('hod_status')->nullable();      // 1 approved, 2 rejected
            $table->string('hod_by', 20)->nullable();
            $table->date('hod_on')->nullable();
            $table->string('hod_remarks', 100)->nullable();
            $table->unsignedTinyInteger('accounts_status')->nullable();
            $table->string('accounts_by', 20)->nullable();
            $table->date('accounts_on')->nullable();
            $table->string('accounts_remarks', 100)->nullable();
            $table->timestamps();
        });
        Schema::create('pur_advance_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('pur_advance_requests')->cascadeOnDelete();
            $table->date('payment_date');
            $table->string('reference', 30);
            $table->decimal('amount', 16, 2);
            $table->string('entered_by', 20)->nullable();
            $table->timestamps();
        });

        // ---- Request for quotation (Pur_RFQMaster, Pur_RFQDetails)
        Schema::create('pur_rfqs', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('number', 14)->unique();                     // RFQ + yymmdd + 2 digits
            $table->date('rfq_date');
            $table->foreignId('supplier_id')->constrained('pur_suppliers');
            foreach (['price_basis', 'packing', 'insurance', 'payment_terms', 'freight', 'freight_forwarder', 'despatch'] as $text) {
                $table->string($text, 60)->nullable();
            }
            $table->string('special_instruction', 150)->nullable();
            $table->string('ld_clause', 150)->nullable();
            $table->string('notes', 300)->nullable();
            $table->string('raised_by', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('pur_rfq_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('pur_rfqs')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('part_number', 60);
            $table->decimal('qty', 14, 3);
            $table->date('required_date')->nullable();
            $table->timestamps();
        });

        // ---- Failure analysis of late serial numbers (Pur_FailAnalysis)
        Schema::create('pur_failure_analyses', function (Blueprint $table) {
            $table->id();
            $table->string('wo_no', 14);
            $table->string('serial_no', 24);
            $table->unsignedSmallInteger('reason_code');
            $table->string('remarks', 150)->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['wo_no', 'serial_no']);
        });
    }

    public function down(): void
    {
        Schema::table('pur_orders', fn (Blueprint $t) => $t->dropColumn(['amend_reason_code', 'amend_flags']));
        Schema::table('pur_order_lines', fn (Blueprint $t) => $t->dropColumn(['oa_received_on', 'oa_entered_by', 'supplier_date_history', 'date_entered_by', 'date_entered_on',
            'supplier_status', 'delay_reason', 'lc_dap_ct3', 'excess_remarks', 'critical']));
        foreach (['pur_failure_analyses', 'pur_rfq_lines', 'pur_rfqs', 'pur_advance_payments', 'pur_advance_requests', 'pur_evaluation_points', 'pur_evaluation_scopes',
            'pur_evaluations', 'pur_resource_maps', 'pur_lead_times', 'pur_part_code_groups', 'pur_supplier_groups', 'pur_misc_activities', 'pur_assessment_methods',
            'pur_assessment_agendas', 'pur_fail_reasons', 'pur_amend_reasons', 'pur_natures', 'pur_part_sub_groups', 'pur_part_groups'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

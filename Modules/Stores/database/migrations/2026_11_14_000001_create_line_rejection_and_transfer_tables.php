<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Line rejection (old LineRej): raised by Assembly or Stores, Purchase comments, Quality decides, Stores acts
        Schema::create('str_line_rejections', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('unit')->index();
            $table->string('lr_no', 20)->unique();
            $table->date('lr_date');
            $table->char('source', 1)->default('S'); // A assembly, S stock
            $table->string('iss_no', 20)->nullable();
            $table->string('issue_no', 20)->nullable();
            $table->unsignedBigInteger('issue_line_id')->nullable();
            $table->string('part_number', 60)->index();
            $table->string('batch_no', 40)->nullable();
            $table->decimal('qty', 14, 3);
            $table->decimal('unit_value', 14, 4)->default(0);
            $table->string('rejected_by_code', 20)->nullable();
            $table->string('remarks', 300)->nullable();
            // Purchase
            $table->foreignId('supplier_id')->nullable()->constrained('pur_suppliers')->nullOnDelete();
            $table->string('supplier_ref', 40)->nullable();
            foreach (['sup_replace', 'rw_in_house', 'rw_supplier', 'ret_rm_supplier', 'rm_scrap', 'ret_mc_supplier', 'app_concession'] as $column) {
                $table->decimal($column, 14, 3)->default(0);
            }
            $table->string('purchase_by_code', 20)->nullable();
            $table->date('purchase_on')->nullable();
            $table->string('purchase_remarks', 300)->nullable();
            // Quality
            foreach (['qty_rework', 'qty_scrap', 'qty_nrdc', 'qty_dc_return', 'qty_use_as_is', 'cause_purchase', 'cause_quality', 'cause_assembly'] as $column) {
                $table->decimal($column, 14, 3)->default(0);
            }
            $table->string('qa_by_code', 20)->nullable();
            $table->date('qa_on')->nullable();
            $table->string('qa_remarks', 300)->nullable();
            // What Stores has done of the decision
            foreach (['rework_entered', 'scrap_entered', 'nrdc_entered', 'dc_return_entered'] as $column) {
                $table->decimal($column, 14, 3)->default(0);
            }
            $table->timestamps();
        });

        Schema::table('str_dcs', function (Blueprint $table) {
            $table->unsignedBigInteger('line_rejection_id')->nullable()->after('grn_no');
            $table->string('line_rejection_no', 20)->nullable()->after('line_rejection_id');
            $table->string('debit_note_no', 40)->nullable()->after('taxable_value');
            $table->date('debit_note_date')->nullable()->after('debit_note_no');
        });

        Schema::table('str_issue_lines', function (Blueprint $table) {
            $table->decimal('qty_line_rejected', 14, 3)->default(0)->after('qty_returned');
        });

        Schema::table('str_issue_orders', function (Blueprint $table) {
            $table->string('remarks', 300)->nullable();
            $table->string('ordered_by_code', 20)->nullable();
            $table->string('reversed_by_code', 20)->nullable();
            $table->date('reversed_on')->nullable();
        });

        Schema::create('str_unit_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_no', 20)->unique();
            $table->date('transfer_date');
            $table->unsignedSmallInteger('from_unit')->index();
            $table->unsignedSmallInteger('to_unit')->index();
            $table->string('part_number', 60);
            $table->decimal('qty', 14, 3);
            $table->decimal('unit_value', 14, 4)->default(0);
            $table->string('remarks', 300)->nullable();
            $table->unsignedTinyInteger('status')->default(0); // 0 in transit, 1 accepted, 2 refused
            $table->string('raised_by_code', 20)->nullable();
            $table->string('decided_by_code', 20)->nullable();
            $table->date('decided_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('str_unit_transfers');
        Schema::table('str_issue_orders', fn (Blueprint $table) => $table->dropColumn(['remarks', 'ordered_by_code', 'reversed_by_code', 'reversed_on']));
        Schema::table('str_issue_lines', fn (Blueprint $table) => $table->dropColumn('qty_line_rejected'));
        Schema::table('str_dcs', fn (Blueprint $table) => $table->dropColumn(['line_rejection_id', 'line_rejection_no', 'debit_note_no', 'debit_note_date']));
        Schema::dropIfExists('str_line_rejections');
    }
};

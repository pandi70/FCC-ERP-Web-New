<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Stores outward: issue slips, return notes, all delivery challans and their returns, stock adjustments. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('str_issues', function (Blueprint $table) { // IssIssMaster
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('issue_no', 20)->unique();
            $table->string('iss_no', 20)->index();
            $table->string('serial_no', 40)->nullable();
            $table->date('issue_date');
            $table->string('issued_to_code', 20)->nullable();
            $table->string('issued_by_code', 20)->nullable();
            $table->string('remarks', 300)->nullable();
            $table->timestamps();
        });
        Schema::create('str_issue_lines', function (Blueprint $table) { // ISSIssDetails
            $table->id();
            $table->foreignId('issue_id')->constrained('str_issues')->cascadeOnDelete();
            $table->unsignedSmallInteger('sno');
            $table->string('part_number', 60)->index();
            $table->decimal('qty', 14, 3);
            $table->decimal('qty_returned', 14, 3)->default(0);
            $table->decimal('unit_value', 16, 4)->default(0);
        });
        Schema::create('str_return_notes', function (Blueprint $table) { // RETMaster
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('ret_no', 20)->unique();
            $table->date('ret_date');
            $table->foreignId('issue_id')->nullable()->constrained('str_issues')->nullOnDelete();
            $table->string('issue_no', 20)->nullable();
            $table->string('iss_no', 20)->nullable();
            $table->string('serial_no', 40)->nullable();
            $table->string('reason', 200)->nullable();
            $table->string('raised_by_code', 20)->nullable();
            $table->boolean('accepted')->default(false);
            $table->string('accepted_by_code', 20)->nullable();
            $table->date('accepted_on')->nullable();
            $table->timestamps();
        });
        Schema::create('str_return_note_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_note_id')->constrained('str_return_notes')->cascadeOnDelete();
            $table->foreignId('issue_line_id')->nullable()->constrained('str_issue_lines')->nullOnDelete();
            $table->string('part_number', 60);
            $table->decimal('qty', 14, 3);
        });

        Schema::create('str_dcs', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('dc_no', 24)->unique();
            $table->string('dc_type', 16)->index(); // returnable, non_returnable, rework, subcontract, manual
            $table->date('dc_date');
            $table->foreignId('supplier_id')->nullable()->constrained('pur_suppliers')->nullOnDelete();
            $table->string('supplier_name', 120)->nullable();
            $table->foreignId('order_id')->nullable()->constrained('pur_orders')->nullOnDelete();
            $table->string('po_no', 20)->nullable()->index();
            $table->string('grn_no', 20)->nullable();
            $table->foreignId('transporter_id')->nullable()->constrained('str_transporters')->nullOnDelete();
            $table->string('lr_no', 40)->nullable();
            $table->string('eway_bill_no', 30)->nullable();
            $table->string('remarks', 300)->nullable();
            $table->decimal('cgst', 6, 2)->default(0);
            $table->decimal('sgst', 6, 2)->default(0);
            $table->decimal('igst', 6, 2)->default(0);
            $table->decimal('taxable_value', 16, 2)->default(0);
            $table->string('created_by_code', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('str_dc_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dc_id')->constrained('str_dcs')->cascadeOnDelete();
            $table->unsignedSmallInteger('sno');
            $table->string('part_number', 60)->index();   // what leaves (raw material on a sub-contract DC)
            $table->string('description')->nullable();
            $table->string('batch_no', 40)->nullable();
            $table->decimal('qty', 14, 3);
            $table->decimal('unit_value', 16, 4)->default(0);
            $table->decimal('returned_qty', 14, 3)->default(0);
            $table->unsignedSmallInteger('po_line_no')->nullable();   // sub-contract and rework
            $table->string('output_part', 60)->nullable();            // what comes back as a finished part
            $table->decimal('input_per_output', 12, 4)->default(1);
            $table->decimal('grn_qty', 14, 3)->default(0);            // output received by GRN
        });
        Schema::create('str_dc_returns', function (Blueprint $table) { // M_DC_RetMaster, RetDcMaster
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('ret_no', 24)->unique();
            $table->foreignId('dc_id')->constrained('str_dcs')->cascadeOnDelete();
            $table->date('ret_date');
            $table->string('supplier_dc_no', 40)->nullable();
            $table->date('supplier_dc_date')->nullable();
            $table->string('reason', 200)->nullable();
            $table->foreignId('transporter_id')->nullable()->constrained('str_transporters')->nullOnDelete();
            $table->string('lr_no', 40)->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('str_dc_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dc_return_id')->constrained('str_dc_returns')->cascadeOnDelete();
            $table->foreignId('dc_line_id')->constrained('str_dc_lines')->cascadeOnDelete();
            $table->decimal('qty', 14, 3);
        });

        Schema::table('str_grn_lines', function (Blueprint $table) {
            $table->decimal('rework_dc_qty', 14, 3)->default(0); // GRNPartDetails.Rwdcqty
            $table->decimal('nrdc_dc_qty', 14, 3)->default(0);   // GRNPartDetails.nrdcq
        });

        Schema::create('str_adjustments', function (Blueprint $table) { // StockAccuracy
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('adj_no', 20)->index();
            $table->date('adj_date');
            $table->string('part_number', 60)->index();
            $table->decimal('qty_in', 14, 3)->default(0);
            $table->decimal('qty_out', 14, 3)->default(0);
            $table->decimal('unit_value', 16, 4)->default(0);
            $table->string('remarks', 300)->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('str_part_changes', function (Blueprint $table) { // ChangePartNum
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('chg_no', 20)->unique();
            $table->date('chg_date');
            $table->string('from_part', 60);
            $table->string('to_part', 60);
            $table->decimal('from_qty', 14, 3);
            $table->decimal('to_qty', 14, 3);
            $table->string('remarks', 300)->nullable();
            $table->string('raised_by_code', 20)->nullable();
            $table->string('approved_by_code', 20)->nullable();
            $table->date('approved_on')->nullable();
            $table->timestamps();
        });
        Schema::create('str_end_bits', function (Blueprint $table) { // STR_EndBits
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('eb_no', 20)->unique();
            $table->string('part_number', 60);
            $table->decimal('qty', 14, 3);
            $table->string('remarks', 300)->nullable();
            $table->unsignedTinyInteger('status')->default(0); // 0 raised, 1 approved, 2 rejected
            $table->string('raised_by_code', 20)->nullable();
            $table->string('approved_by_code', 20)->nullable();
            $table->date('approved_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('str_grn_lines', fn (Blueprint $table) => $table->dropColumn(['rework_dc_qty', 'nrdc_dc_qty']));
        foreach (['str_end_bits', 'str_part_changes', 'str_adjustments', 'str_dc_return_lines', 'str_dc_returns', 'str_dc_lines', 'str_dcs', 'str_return_note_lines', 'str_return_notes', 'str_issue_lines', 'str_issues'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

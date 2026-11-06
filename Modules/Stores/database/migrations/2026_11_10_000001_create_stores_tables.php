<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock and Goods Receipt Notes. Every stock change is one row in str_stock_movements;
 * str_stock is the current balance (desktop StockMaster, ratemaster, GRNMaster, GRNPartDetails).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('str_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('unit')->primary();
            $table->date('open_month'); // first day of the month stock documents may be entered in (Preferences.StockClDate)
            $table->timestamps();
        });

        Schema::create('str_stock', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('part_number', 60);
            $table->decimal('on_hand', 14, 3)->default(0);
            $table->decimal('import_qty', 14, 3)->default(0); // of on_hand, imported
            $table->decimal('scrap', 14, 3)->default(0);
            $table->decimal('nrdc', 14, 3)->default(0);
            $table->decimal('unit_value', 16, 4)->default(0); // weighted average rate
            $table->boolean('non_moving')->default(false);
            $table->timestamps();
            $table->unique(['unit', 'part_number']);
            $table->index('part_number');
        });

        Schema::create('str_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('part_number', 60);
            $table->date('moved_on');
            $table->string('type', 16);
            $table->string('doc_no', 30)->nullable();
            $table->unsignedSmallInteger('doc_line')->nullable();
            $table->decimal('qty_in', 14, 3)->default(0);
            $table->decimal('qty_out', 14, 3)->default(0);
            $table->decimal('balance', 14, 3);
            $table->decimal('unit_value', 16, 4)->default(0);
            $table->string('remarks', 200)->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->timestamps();
            $table->index(['unit', 'part_number', 'moved_on']);
            $table->index('doc_no');
        });

        Schema::create('str_transporters', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('vehicle_no', 30)->nullable();
            $table->string('vehicle_name', 50)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('email', 80)->nullable();
            $table->string('gst_no', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('str_grns', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('grn_no', 20)->unique();
            $table->date('grn_date');
            $table->foreignId('order_id')->nullable()->constrained('pur_orders')->nullOnDelete();
            $table->string('po_no', 20);
            $table->date('po_date')->nullable();
            $table->unsignedTinyInteger('po_type')->default(0);
            $table->foreignId('supplier_id')->nullable()->constrained('pur_suppliers')->nullOnDelete();
            $table->string('supplier_name', 120)->nullable();
            $table->string('invoice_no', 40)->nullable();
            $table->date('invoice_date')->nullable();
            $table->string('gate_no', 20)->nullable();
            $table->date('gate_date')->nullable();
            $table->foreignId('transporter_id')->nullable()->constrained('str_transporters')->nullOnDelete();
            $table->string('lr_no', 40)->nullable();
            $table->string('stores_remarks', 500)->nullable();
            $table->unsignedTinyInteger('status')->default(0);
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->decimal('exchange_rate', 12, 4)->nullable();
            $table->decimal('total_value', 16, 2)->default(0);
            $table->date('qa_date')->nullable();
            $table->string('qa_by_code', 20)->nullable();
            $table->string('qa_remarks', 500)->nullable();
            $table->string('quarantine_remarks', 500)->nullable();
            $table->unsignedSmallInteger('qc_delay_reason_id')->nullable();
            $table->string('bill_no', 40)->nullable();
            $table->date('bill_date')->nullable();
            $table->string('bill_pass_no', 30)->nullable();
            $table->date('bill_pass_date')->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();
            $table->index(['supplier_id', 'invoice_no']);
            $table->index('po_no');
        });

        Schema::create('str_grn_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grn_id')->constrained('str_grns')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no'); // PO serial number
            $table->string('part_number', 60);
            $table->string('description')->nullable();
            $table->string('uom', 20)->nullable();
            $table->string('batch_no', 40)->nullable(); // casting / heat / batch number
            $table->decimal('qty_received', 14, 3)->default(0);
            // Quality's split of the received quantity (they always add up to qty_received once inspected)
            $table->decimal('qty_accepted', 14, 3)->default(0);
            $table->decimal('qty_quarantine', 14, 3)->default(0);
            $table->decimal('qty_quarantine_accepted', 14, 3)->default(0);
            $table->decimal('qty_conditional', 14, 3)->default(0);
            $table->decimal('qty_rework', 14, 3)->default(0);
            $table->decimal('qty_rejected', 14, 3)->default(0);
            $table->decimal('qty_scrap', 14, 3)->default(0);
            $table->decimal('qty_nrdc', 14, 3)->default(0);
            $table->decimal('unit_value', 16, 4)->default(0);
            $table->decimal('tax_unit_value', 16, 4)->default(0);
            $table->decimal('weight', 12, 4)->nullable();
            $table->string('hs_code', 20)->nullable();
            $table->timestamps();
            $table->index('part_number');
        });
    }

    public function down(): void
    {
        foreach (['str_grn_lines', 'str_grns', 'str_transporters', 'str_stock_movements', 'str_stock', 'str_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

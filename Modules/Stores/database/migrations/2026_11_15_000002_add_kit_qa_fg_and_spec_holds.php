<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Planning's kit request: valve orders cannot be issued without it
        Schema::table('str_issue_orders', function (Blueprint $table) {
            $table->string('kit_by_code', 20)->nullable();
            $table->date('kit_on')->nullable();
        });
        Schema::table('mrp_serials', function (Blueprint $table) {
            $table->boolean('spare')->default(false)->after('tag_no');
        });

        // Goods back on returnable DCs wait for Quality before they enter stock
        Schema::table('str_dc_returns', function (Blueprint $table) {
            $table->boolean('needs_qa')->default(false);
            $table->string('qa_by_code', 20)->nullable();
            $table->date('qa_on')->nullable();
            $table->string('qa_remarks', 300)->nullable();
        });
        Schema::table('str_dc_return_lines', function (Blueprint $table) {
            foreach (['acc_qty', 'scrap_qty', 'nrdc_qty'] as $column) {
                $table->decimal($column, 14, 3)->default(0);
            }
        });

        Schema::create('str_fg_components', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('unit')->index();
            $table->string('fg_no', 20)->unique();
            $table->date('fg_date');
            $table->string('iss_no', 20)->index();
            $table->string('serial_no', 40)->nullable();
            $table->decimal('qty', 14, 3);
            $table->boolean('cancel_serial')->default(false);
            $table->string('remarks', 300)->nullable();
            $table->string('raised_by_code', 20)->nullable();
            $table->string('stores_by_code', 20)->nullable();
            $table->date('stores_on')->nullable();
            $table->timestamps();
        });
        Schema::create('str_fg_component_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fg_id')->constrained('str_fg_components')->cascadeOnDelete();
            $table->unsignedSmallInteger('sno');
            $table->string('part_number', 60);
            $table->decimal('issued_qty', 14, 3)->default(0);
            $table->decimal('stock_qty', 14, 3)->default(0);
        });

        // A serial with an open spec amendment waits for its new BOM before an assembly order
        Schema::create('bom_spec_amendments', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('unit')->index();
            $table->string('amendment_no', 30);
            $table->date('amendment_date');
            $table->string('wo_no', 20)->nullable();
            $table->string('serial_no', 40)->index();
            $table->string('remarks', 300)->nullable();
            $table->string('bom_no', 20)->nullable();
            $table->boolean('cancelled')->default(false);
            $table->string('raised_by_code', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_spec_amendments');
        Schema::dropIfExists('str_fg_component_lines');
        Schema::dropIfExists('str_fg_components');
        Schema::table('str_dc_return_lines', fn (Blueprint $table) => $table->dropColumn(['acc_qty', 'scrap_qty', 'nrdc_qty']));
        Schema::table('str_dc_returns', fn (Blueprint $table) => $table->dropColumn(['needs_qa', 'qa_by_code', 'qa_on', 'qa_remarks']));
        Schema::table('mrp_serials', fn (Blueprint $table) => $table->dropColumn('spare'));
        Schema::table('str_issue_orders', fn (Blueprint $table) => $table->dropColumn(['kit_by_code', 'kit_on']));
    }
};

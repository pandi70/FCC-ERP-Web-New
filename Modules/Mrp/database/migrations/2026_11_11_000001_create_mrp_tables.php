<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MRP (desktop 05.MRP): what it reads (serials with their assembly BOMs, issue orders) and what each run writes
 * (shortages and indents, desktop Shortages, Indents, IndentParam).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mrp_serials', function (Blueprint $table) { // WODetails
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('wo_no', 20);
            $table->string('serial_no', 40);
            $table->string('tag_no', 60)->nullable();
            $table->string('bom_no', 20)->nullable();
            $table->decimal('qty', 12, 3)->default(0);
            $table->decimal('issued_qty', 12, 3)->default(0);
            $table->decimal('fg_to_component_qty', 12, 3)->default(0);
            $table->date('assembly_date')->nullable();   // MS-4B
            $table->date('delivery_date')->nullable();
            $table->unsignedTinyInteger('status')->default(0);
            $table->unsignedTinyInteger('old_status')->default(0);
            $table->string('hold_status', 2)->nullable();
            $table->string('manufacture_status', 20)->nullable();
            $table->timestamps();
            $table->unique(['wo_no', 'serial_no']);
            $table->index('serial_no');
        });

        Schema::create('bom_assemblies', function (Blueprint $table) { // BOMMaster
            $table->id();
            $table->string('bom_no', 20)->unique();
            $table->date('bom_date')->nullable();
            $table->string('wo_no', 20)->nullable();
            $table->string('serial_no', 40)->nullable()->index();
            $table->unsignedSmallInteger('status')->default(0);
            $table->unsignedSmallInteger('process_status')->default(0);
            $table->boolean('automation')->default(false);
            $table->date('planned_delivery')->nullable();
            $table->string('planned_by', 20)->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('bom_assembly_lines', function (Blueprint $table) { // BOMDetailMaster
            $table->id();
            $table->string('bom_no', 20)->index();
            $table->unsignedSmallInteger('sno');
            $table->string('part_number', 60);
            $table->decimal('qty', 12, 3)->default(0);
            $table->string('part_type', 2)->nullable();  // P, M, A, X (cluster)
            $table->string('part_name', 40)->nullable(); // tree or cluster name
            $table->unsignedSmallInteger('lead_days')->default(0);
        });

        Schema::create('bom_assembly_cluster_lines', function (Blueprint $table) { // BOMClusterDetailMaster
            $table->id();
            $table->string('bom_no', 20);
            $table->string('cluster_no', 40);
            $table->string('part_number', 60);
            $table->decimal('qty', 12, 3)->default(0);
            $table->string('part_type', 2)->nullable();
            $table->string('tree_no', 40)->nullable();
            $table->unsignedSmallInteger('lead_days')->default(0);
            $table->index(['bom_no', 'cluster_no']);
        });

        Schema::create('str_issue_orders', function (Blueprint $table) { // ISSOrder
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('iss_no', 20)->unique();
            $table->string('order_no', 20)->nullable();
            $table->string('serial_no', 40)->nullable()->index();
            $table->string('bom_no', 20)->nullable();
            $table->date('iss_date')->nullable();
            $table->unsignedTinyInteger('iss_type')->default(0);
            $table->unsignedTinyInteger('status')->default(0);
            $table->unsignedTinyInteger('completed')->default(0);
            $table->boolean('system_generated')->default(false);
            $table->string('part_number', 60)->nullable();
            $table->decimal('ord_qty', 12, 3)->default(0);
            $table->decimal('comp_qty', 12, 3)->default(0);
            $table->date('due_date')->nullable();
            $table->timestamps();
        });

        Schema::create('str_issue_order_lines', function (Blueprint $table) { // ISSOrderPartDetails
            $table->id();
            $table->string('iss_no', 20)->index();
            $table->unsignedSmallInteger('sno');
            $table->string('part_number', 60);
            $table->decimal('qty_required', 14, 3)->default(0);
            $table->decimal('qty_issued', 14, 3)->default(0);
            $table->decimal('qty_rejected', 14, 3)->default(0);
            $table->decimal('unit_value', 16, 4)->default(0);
        });

        Schema::create('mrp_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->string('run_by', 30)->nullable();
            $table->unsignedInteger('serials')->default(0);
            $table->unsignedInteger('shortage_rows')->default(0);
            $table->unsignedInteger('indent_parts')->default(0);
            $table->decimal('to_order_qty', 16, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('mrp_shortages', function (Blueprint $table) { // only the latest run is kept
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->foreignId('run_id')->constrained('mrp_runs')->cascadeOnDelete();
            $table->string('wo_no', 20)->nullable()->index();
            $table->string('serial_no', 40)->nullable()->index();
            $table->string('bom_no', 20)->nullable();
            $table->string('misc_order', 20)->nullable();
            $table->string('part_number', 60)->index();
            $table->string('part_type', 2)->nullable();
            $table->string('tree_no', 40)->nullable();
            $table->unsignedTinyInteger('level')->default(0);
            $table->unsignedSmallInteger('lead_days')->default(0);
            $table->date('plan_date')->nullable();
            $table->decimal('required', 14, 3)->default(0);
            $table->decimal('allocated', 14, 3)->default(0);
            $table->decimal('shortage', 14, 3)->default(0);
            $table->decimal('inspection_qty', 14, 3)->default(0);
            $table->decimal('ordered_qty', 14, 3)->default(0);
            $table->decimal('to_order', 14, 3)->default(0);
            $table->string('references', 300)->nullable(); // GRNs and POs covering the shortage
        });

        Schema::create('mrp_indents', function (Blueprint $table) { // only the latest run is kept
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->foreignId('run_id')->constrained('mrp_runs')->cascadeOnDelete();
            $table->string('part_number', 60)->index();
            $table->string('part_type', 2)->nullable();
            $table->decimal('demand', 14, 3)->default(0);
            $table->decimal('reorder_level', 14, 3)->default(0);
            $table->decimal('stock', 14, 3)->default(0);
            $table->decimal('inspection_qty', 14, 3)->default(0);
            $table->decimal('ordered_qty', 14, 3)->default(0);
            $table->decimal('qty', 14, 3)->default(0);     // to buy
            $table->unsignedSmallInteger('lead_days')->default(0);
            $table->date('need_by')->nullable();           // earliest plan date
            $table->date('del_date')->nullable();          // today + lead days
            $table->string('last_supplier', 120)->nullable();
        });
    }

    public function down(): void
    {
        foreach (['mrp_indents', 'mrp_shortages', 'mrp_runs', 'str_issue_order_lines', 'str_issue_orders', 'bom_assembly_cluster_lines', 'bom_assembly_lines', 'bom_assemblies', 'mrp_serials'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

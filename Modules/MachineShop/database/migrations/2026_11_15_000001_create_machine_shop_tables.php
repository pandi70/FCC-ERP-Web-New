<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ms_machines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('machine_type', 60)->nullable();
            $table->string('make', 80)->nullable();
            $table->decimal('hourly_cost', 12, 2)->default(0);
            $table->boolean('inactive')->default(false);
            $table->timestamps();
        });
        Schema::create('ms_operations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->boolean('stellite')->default(false);
            $table->timestamps();
        });
        foreach (['ms_cancel_reasons', 'ms_return_reasons'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('reason', 150);
            });
        }

        // WPS: welding procedure masters (desktop 11.MachineShop)
        Schema::create('ms_wps_base', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->index(); // weld_type, process, base_material, filler_metal, thickness
            $table->string('description', 120);
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('ms_wps_docs', function (Blueprint $table) {
            $table->id();
            $table->string('wps_number', 40);
            $table->unsignedSmallInteger('issue_number')->default(0);
            $table->string('description', 255)->nullable();
            $table->boolean('active')->default(true);
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['wps_number', 'issue_number']);
        });
        Schema::create('ms_wps', function (Blueprint $table) {
            $table->id();
            foreach (['weld_type_id', 'process_id', 'base_material_id', 'filler_metal_id', 'thickness_id'] as $column) {
                $table->foreignId($column)->constrained('ms_wps_base');
            }
            $table->foreignId('wps_doc_id')->constrained('ms_wps_docs');
            $table->date('qualified_on')->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('ms_wps_materials', function (Blueprint $table) {
            $table->id();
            $table->string('material_code', 40);
            $table->string('operation_code', 20);
            $table->foreignId('wps_doc_id')->constrained('ms_wps_docs');
            $table->boolean('active')->default(true);
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['material_code', 'operation_code', 'wps_doc_id'], 'ms_wps_materials_key');
        });

        Schema::create('ms_shop_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('unit')->index();
            $table->string('order_no', 20)->unique();
            $table->date('order_date');
            $table->string('part_number', 60)->index();
            $table->decimal('qty', 14, 3);
            $table->date('req_date')->nullable();
            $table->date('exp_date')->nullable();
            $table->date('org_exp_date')->nullable();
            $table->string('serial_no', 40)->nullable();
            $table->string('raised_by_code', 20)->nullable();
            $table->unsignedTinyInteger('prod_status')->default(0); // 0 waiting, 1 with Engineering, 2 accepted
            $table->string('prod_by_code', 20)->nullable();
            $table->boolean('eng_required')->default(false);
            $table->boolean('eng_done')->default(false);
            $table->string('eng_by_code', 20)->nullable();
            $table->boolean('issued')->default(false);
            foreach (['acc_qty', 'rej_qty', 'can_qty', 'crn_qty', 'sc_qty', 'sc_po_qty', 'grn_acc_qty', 'grn_rej_qty'] as $column) {
                $table->decimal($column, 14, 3)->default(0);
            }
            $table->boolean('sc_flag')->default(false);
            $table->unsignedSmallInteger('sc_from_seq')->nullable();
            $table->unsignedSmallInteger('sc_to_seq')->nullable();
            $table->date('sc_req_date')->nullable();
            $table->string('sc_by_code', 20)->nullable();
            $table->decimal('est_cost', 14, 2)->default(0);
            $table->decimal('act_cost', 14, 2)->default(0);
            $table->string('cancel_by_code', 20)->nullable();
            $table->date('cancel_on')->nullable();
            $table->string('prod_cancel_by_code', 20)->nullable();
            $table->date('prod_cancel_on')->nullable();
            $table->foreignId('cancel_reason_id')->nullable()->constrained('ms_cancel_reasons')->nullOnDelete();
            $table->string('cancel_remarks', 300)->nullable();
            $table->string('delay_reason', 200)->nullable();
            $table->foreignId('joint_wps_id')->nullable()->constrained('ms_wps_docs')->nullOnDelete();
            $table->foreignId('overlay_wps_id')->nullable()->constrained('ms_wps_docs')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('ms_order_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('ms_shop_orders')->cascadeOnDelete();
            $table->unsignedSmallInteger('sno');
            $table->string('part_number', 60);
            $table->decimal('qty', 14, 3);
            $table->string('heat_no', 40)->nullable();
            $table->decimal('issued_qty', 14, 3)->default(0);
            $table->decimal('unit_value', 14, 4)->default(0);
            $table->string('issued_by_code', 20)->nullable();
            $table->date('issued_on')->nullable();
        });
        Schema::create('ms_order_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('ms_shop_orders')->cascadeOnDelete();
            $table->unsignedSmallInteger('sno');
            $table->string('op_code', 20);
            $table->string('machine_code', 20);
            $table->decimal('run_time', 10, 2)->default(0);
            $table->decimal('set_time', 10, 2)->default(0);
            $table->decimal('est_cost', 14, 2)->default(0);
            $table->decimal('act_cost', 14, 2)->default(0);
            $table->string('by_code', 20)->nullable();
            $table->unique(['order_id', 'sno']);
        });
        Schema::create('ms_log_sheet', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('unit')->index();
            $table->date('log_date');
            $table->string('shift', 2);
            $table->string('operator_code', 20);
            $table->string('order_no', 20)->index();
            $table->unsignedSmallInteger('seq')->nullable();
            $table->string('machine_code', 20)->nullable();
            $table->string('op_code', 20)->nullable();
            $table->string('part_number', 60)->nullable();
            foreach (['op_qty', 'acc_qty', 'rw_qty', 'rej_qty', 'not_completed_qty'] as $column) {
                $table->decimal($column, 14, 3)->default(0);
            }
            $table->dateTime('start_at')->nullable();
            $table->dateTime('end_at')->nullable();
            $table->unsignedInteger('setting_min')->default(0);
            $table->unsignedInteger('breakdown_min')->default(0);
            $table->unsignedInteger('cycle_min')->default(0);
            $table->boolean('rework')->default(false);
            $table->boolean('posted')->default(false);
            $table->string('remarks', 300)->nullable();
            $table->string('entered_by_code', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('ms_op_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('ms_shop_orders')->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->string('op_code', 20)->nullable();
            $table->string('machine_code', 20)->nullable();
            $table->decimal('qty', 14, 3);
            foreach (['acc_qty', 'rw_qty', 'rej_qty', 'rw_done_qty'] as $column) {
                $table->decimal($column, 14, 3)->default(0);
            }
            $table->boolean('rework')->default(false);
            $table->date('op_date')->nullable();
            $table->string('shift', 2)->nullable();
            $table->string('operator_code', 20)->nullable();
            $table->decimal('act_run', 10, 2)->default(0);
            $table->decimal('act_set', 10, 2)->default(0);
            $table->decimal('act_cost', 14, 2)->default(0);
            $table->string('qa_by_code', 20)->nullable();
            $table->date('qa_on')->nullable();
            $table->string('remarks', 300)->nullable();
            $table->foreignId('log_id')->nullable()->constrained('ms_log_sheet')->nullOnDelete();
        });
        Schema::create('ms_srns', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('unit')->index();
            $table->string('srn_no', 20)->unique();
            $table->date('srn_date');
            $table->string('order_no', 20)->index(); // shop order or line rejection
            $table->string('ret_srn_no', 20)->nullable();
            $table->string('part_number', 60);
            $table->string('heat_no', 40)->nullable();
            foreach (['raised_qty', 'accepted_qty', 'scrap_qty', 'nrdc_qty', 'return_qty', 'process_def_qty', 'material_def_qty'] as $column) {
                $table->decimal($column, 14, 3)->default(0);
            }
            $table->string('raised_by_code', 20)->nullable();
            $table->string('prod_remarks', 300)->nullable();
            $table->string('qa_by_code', 20)->nullable();
            $table->date('qa_on')->nullable();
            $table->string('qa_remarks', 300)->nullable();
            $table->foreignId('return_reason_id')->nullable()->constrained('ms_return_reasons')->nullOnDelete();
            $table->string('return_operator_code', 20)->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained('pur_suppliers')->nullOnDelete();
            $table->boolean('store_received')->default(false);
            $table->string('store_by_code', 20)->nullable();
            $table->date('store_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ms_srns', 'ms_op_entries', 'ms_log_sheet', 'ms_order_operations', 'ms_order_materials', 'ms_shop_orders', 'ms_wps_materials', 'ms_wps', 'ms_wps_docs', 'ms_wps_base', 'ms_return_reasons', 'ms_cancel_reasons', 'ms_operations', 'ms_machines'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

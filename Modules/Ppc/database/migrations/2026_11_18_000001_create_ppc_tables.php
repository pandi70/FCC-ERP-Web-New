<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PPC (desktop "09.PPC"): masters, assembly orders, paint index, validation plan, resources, MS-5C rescheduling. */
return new class extends Migration
{
    public function up(): void
    {
        $std = (require dirname(__DIR__, 2).'/config/ppc.php')['std_columns'];
        $code = function (string $name, int $length, array $extra = []) {
            Schema::create($name, function (Blueprint $table) use ($length, $extra) {
                $table->id();
                $table->string('code', $length)->unique();
                $table->string('description', 100);
                foreach ($extra as $column) {
                    $table->boolean($column)->default(false);
                }
                $table->timestamps();
            });
        };
        $code('ppc_ao_types', 2, ['active']);
        $code('ppc_ao_statuses', 2, ['active']);
        $code('ppc_colour_shades', 4, ['active']);
        $code('ppc_calib_statuses', 2);
        $code('ppc_inst_types', 2);
        $code('ppc_test_types', 2);
        $code('ppc_test_responsibilities', 2);
        $code('ppc_scopes', 2);
        $code('ppc_res_groups', 4, ['test', 'fasteners', 'others']);

        Schema::create('ppc_res_sub_groups', function (Blueprint $table) {
            $table->id();
            $table->string('group_code', 4);
            $table->string('code', 4);
            $table->string('description', 60);
            $table->timestamps();
            $table->unique(['group_code', 'code']);
        });
        Schema::create('ppc_variants', function (Blueprint $table) {
            $table->id();
            $table->string('ao_type', 2);
            $table->string('code', 4);
            $table->string('description', 100);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['ao_type', 'code']);
        });
        Schema::create('ppc_activities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 5)->unique();
            $table->string('ao_type', 2);
            $table->string('description', 60);
            $table->string('variant_code', 4)->nullable();
            $table->unsignedTinyInteger('level')->default(1);
            $table->string('ref_docs', 40)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('ppc_activity_leaddays', function (Blueprint $table) {
            $table->id();
            $table->string('code', 5)->unique();
            $table->decimal('inch1to4', 6, 1)->default(0);
            $table->decimal('inch6to14', 6, 1)->default(0);
            $table->decimal('inch16up', 6, 1)->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        $times = function (string $name, array $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                $table->string('code', 5)->unique();
                foreach ($columns as $column) {
                    $table->integer($column)->nullable();
                }
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        };
        $times('ppc_std_times_actuator', $std['actuator']);
        $times('ppc_std_times_accessory', $std['accessory']);
        $times('ppc_std_times_valve', $std['valve']);

        Schema::create('ppc_paints', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique(); // paint part number
            $table->string('description', 60);    // product name
            $table->string('generic_name', 60)->nullable();
            $table->decimal('curing_period', 6, 1)->nullable();
            $table->string('thinner_part', 60)->nullable();
            $table->string('pot_life', 10)->nullable();
            $table->string('mixing_ratio', 15)->nullable();
            $table->string('colour_code', 4)->nullable();
            $table->integer('vol_solids')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('ppc_coating_systems', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8);
            $table->unsignedTinyInteger('coat_seq');
            $table->string('paint_part', 60);
            $table->unsignedTinyInteger('coats')->default(1);
            $table->integer('dft')->nullable();
            $table->string('colour_code', 4)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['code', 'coat_seq']);
        });
        Schema::create('ppc_test_equipment', function (Blueprint $table) {
            $table->id();
            $table->string('ao_type', 2);
            $table->integer('size');
            $table->integer('rating');
            $table->string('part_number', 60);
            $table->string('end_finish', 15)->nullable();
            $table->boolean('new_condition')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['ao_type', 'size', 'rating', 'part_number']);
        });
        Schema::create('ppc_test_descriptions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 4)->unique();
            $table->string('description', 100);
            $table->string('ref_doc', 60)->nullable();
            $table->string('type_code', 2)->nullable();
            $table->string('responsibility', 2)->nullable();
            $table->boolean('validation')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('ppc_test_res_maps', function (Blueprint $table) {
            $table->id();
            $table->string('test_code', 4);
            $table->string('group_code', 4);
            $table->string('sub_group_code', 4);
            $table->timestamps();
            $table->unique(['test_code', 'group_code', 'sub_group_code'], 'ppc_test_res_unique');
        });

        // Read-only references from the old ERP
        Schema::create('ppc_actuator_parts', function (Blueprint $table) {
            $table->id();
            $table->string('part_number', 60)->unique();
            $table->string('act_type', 10)->nullable();
            $table->string('act_size', 10)->nullable();
            $table->string('travel', 10)->nullable();
        });
        Schema::create('ppc_serial_specs', function (Blueprint $table) {
            $table->id();
            $table->string('wo_no', 30);
            $table->string('serial_no', 40)->unique();
            $table->string('valve_size', 10)->nullable();
            $table->string('rating', 20)->nullable();
            $table->string('model', 20)->nullable();
            $table->string('description', 200)->nullable();
        });
        Schema::create('ppc_schedule_dates', function (Blueprint $table) {
            $table->id();
            $table->string('wo_no', 30);
            $table->string('serial_no', 40)->unique();
            $table->date('ms4b')->nullable();
            $table->integer('hydro_days')->default(0);
            $table->integer('accessory_days')->default(0);
            $table->integer('assembly_days')->default(0);
            $table->integer('ppc_days')->default(0);
            $table->date('ms6b')->nullable();
        });

        // Transactions
        Schema::create('ppc_assembly_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('unit');
            $table->string('ao_no', 15)->unique();
            $table->string('ao_type', 2);
            $table->date('ao_date');
            $table->string('wo_no', 30);
            $table->string('serial_no', 40);
            $table->decimal('total_lead_days', 8, 2)->default(0);
            $table->string('status', 2)->default('0');
            $table->string('std_time_col', 10)->nullable();
            $table->string('coating_code', 8)->nullable();
            $table->text('notes')->nullable();
            $table->string('raised_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['ao_type', 'wo_no', 'serial_no']);
            $table->index('serial_no');
        });
        Schema::create('ppc_assembly_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('ppc_assembly_orders')->cascadeOnDelete();
            $table->unsignedInteger('seq');
            $table->string('activity_code', 5);
            $table->string('witness', 2)->default('NA');
            $table->decimal('lead_days', 6, 1)->default(0);
        });
        Schema::create('ppc_paint_index', function (Blueprint $table) {
            $table->id();
            $table->string('wo_no', 30);
            $table->string('serial_no', 40);
            $table->string('ao_type', 2);
            $table->string('coating_code', 8);
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['wo_no', 'serial_no', 'ao_type']);
        });
        Schema::create('ppc_ms5c_reschedules', function (Blueprint $table) {
            $table->id();
            $table->string('wo_no', 30);
            $table->string('serial_no', 40);
            $table->date('ms5c_date');
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['wo_no', 'serial_no']);
        });
        Schema::create('ppc_validations', function (Blueprint $table) {
            $table->id();
            $table->string('temp_code', 20)->unique();
            $table->string('wo_no', 30);
            $table->string('serial_no', 40);
            $table->string('test_type', 2);
            $table->string('test_code', 4);
            $table->string('requested_by', 10)->default('FCC');
            $table->string('tpi_scope', 2)->nullable();
            $table->date('plan_date')->nullable();
            $table->string('report_no', 40)->nullable();
            $table->string('refer_serial', 40)->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->string('modified_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['wo_no', 'serial_no', 'test_type', 'test_code']);
        });
        Schema::create('ppc_resources', function (Blueprint $table) {
            $table->id();
            $table->string('part_number', 60)->unique();
            $table->string('group_code', 4);
            $table->string('sub_group_code', 4);
            $table->string('capability', 50);
            $table->string('calib_status', 2);
            $table->date('next_assess_on');
            $table->date('replace_on');
            $table->unsignedInteger('avail_qty')->default(0);
            $table->boolean('max_flag')->default(false);
            $table->boolean('active')->default(true);
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('ppc_paint_instruments', function (Blueprint $table) {
            $table->id();
            $table->string('pi_no', 15)->unique();
            $table->date('pi_date');
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('ppc_paint_instrument_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('ppc_paint_instruments')->cascadeOnDelete();
            $table->string('inst_type', 2);
            $table->string('equipment', 30);
            $table->date('calibrated_on');
            $table->date('due_on');
        });
    }

    public function down(): void
    {
        foreach (['ppc_paint_instrument_lines', 'ppc_paint_instruments', 'ppc_resources', 'ppc_validations', 'ppc_ms5c_reschedules', 'ppc_paint_index', 'ppc_assembly_order_lines', 'ppc_assembly_orders',
            'ppc_schedule_dates', 'ppc_serial_specs', 'ppc_actuator_parts', 'ppc_test_res_maps', 'ppc_test_descriptions', 'ppc_test_equipment', 'ppc_coating_systems', 'ppc_paints',
            'ppc_std_times_valve', 'ppc_std_times_accessory', 'ppc_std_times_actuator', 'ppc_activity_leaddays', 'ppc_activities', 'ppc_variants', 'ppc_res_sub_groups',
            'ppc_res_groups', 'ppc_scopes', 'ppc_test_responsibilities', 'ppc_test_types', 'ppc_inst_types', 'ppc_calib_statuses', 'ppc_colour_shades', 'ppc_ao_statuses', 'ppc_ao_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

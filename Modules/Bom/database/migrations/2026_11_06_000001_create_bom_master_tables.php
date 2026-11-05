<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Bill of Materials masters (desktop "03. Bill Of Materials"). The old table each one
| comes from is noted; the column map is in config/masters.php. Old columns without a
| column here are kept in `extra` (JSON, keyed by old table and column).
*/
return new class extends Migration
{
    public function up(): void
    {
        // Who created / approved it in the old system (employee codes) and in this one.
        $audit = function (Blueprint $table, bool $approval = true) {
            if ($approval) {
                $table->string('approval_status', 10)->default('draft'); // draft | awaiting | returned | approved
                $table->text('return_reason')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
            }
            $table->string('created_by_code', 20)->nullable();
            $table->dateTime('legacy_created_at')->nullable();
            $table->string('approved_by_code', 20)->nullable();
            $table->dateTime('legacy_approved_at')->nullable();
            $table->string('modified_by_code', 20)->nullable();
            $table->dateTime('legacy_modified_at')->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();
            if ($approval) {
                $table->index('approval_status');
            }
        };

        Schema::create('bom_reference_values', function (Blueprint $table) { // PartCodePinMaster, BOM_Auto_PartType, MaterialGroupMaster ...
            $table->id();
            $table->string('list', 30);
            $table->string('code', 40);
            $table->string('name', 255)->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();
            $table->unique(['list', 'code']);
        });

        Schema::create('bom_part_codes', function (Blueprint $table) use ($audit) { // PartCodeMaster
            $table->id();
            $table->string('part_code', 30)->unique();
            $table->string('suggested_part_code', 30)->nullable();
            $table->string('pin', 20)->nullable();
            $table->string('key_number', 60)->nullable();
            $table->string('running_number', 20)->nullable();
            $table->string('description', 1000)->nullable();
            $table->string('part_category', 20)->nullable();
            $table->string('part_type', 20)->nullable();
            $table->string('part_status', 20)->nullable();
            $table->string('group_code', 20)->nullable();
            $table->string('uom', 20)->nullable();
            $table->string('brish_code', 20)->nullable();
            $table->string('ref_document', 150)->nullable();
            $table->string('issue_no', 20)->nullable();
            $table->string('ref_doc_status', 20)->nullable();
            $table->decimal('weight', 14, 4)->nullable();
            $table->text('special_remarks')->nullable();
            foreach (range(1, 4) as $i) {
                $table->string("sub_part_code{$i}", 30)->nullable();
            }
            $table->boolean('rspare')->nullable();
            $table->boolean('manual_tree')->nullable();
            $table->boolean('part_designed')->nullable();
            $table->boolean('tooling_pattern_required')->nullable();
            $audit($table);
            $table->index('pin');
        });

        Schema::create('bom_material_codes', function (Blueprint $table) use ($audit) { // MaterialCodeMaster
            $table->id();
            $table->string('mat_code', 30)->unique();
            $table->string('description', 1000)->nullable();
            $table->string('add_description', 1000)->nullable();
            $table->string('material_group', 20)->nullable();
            $table->string('material_form', 20)->nullable();
            $table->string('material_grade', 40)->nullable();
            $table->string('base_spec', 150)->nullable();
            $table->string('material_flag', 20)->nullable();
            $table->string('part_type', 20)->nullable();
            $table->string('material_status', 20)->nullable();
            $table->string('std_spl', 20)->nullable();
            foreach (['nace', 'ped', 'api', 'impact_test'] as $flag) {
                $table->string($flag, 30)->nullable();
            }
            $table->string('ref_docs', 150)->nullable();
            $table->string('issue_no', 20)->nullable();
            $table->text('special_remarks')->nullable();
            $table->string('inactive_reason', 255)->nullable();
            foreach (range(1, 4) as $i) {
                $table->string("sub_material_code{$i}", 30)->nullable();
            }
            $audit($table);
            $table->index('material_group');
        });

        Schema::create('bom_batch_codes', function (Blueprint $table) use ($audit) { // BOMBatchcodeMaster
            $table->id();
            $table->string('batch_code', 40);
            $table->string('revision_no', 10)->default('0');
            $table->unsignedInteger('sno')->default(0);
            $table->string('description', 1000)->nullable();
            $table->string('ref_docs', 150)->nullable();
            $table->string('issue_no', 20)->nullable();
            $audit($table, false);
            $table->unique(['batch_code', 'revision_no', 'sno']);
        });

        Schema::create('bom_part_numbers', function (Blueprint $table) use ($audit) { // PartNumberMaster + PartNumDetailMaster
            $table->id();
            $table->string('part_number', 60)->unique();
            $table->string('part_code', 30)->nullable();
            $table->string('mat_code', 30)->nullable();
            $table->string('batch_code', 40)->nullable();
            $table->string('cert_code', 20)->nullable();
            $table->string('tpi_code', 20)->nullable();
            $table->string('part_type', 20)->nullable();
            $table->string('part_category', 20)->nullable();
            $table->string('description', 1000)->nullable();
            $table->string('part_name', 255)->nullable();
            $table->string('uom', 20)->nullable();
            $table->string('gl_code', 30)->nullable();
            $table->string('tariff', 30)->nullable();
            foreach (['safety_stock', 'item_cost', 'batch_process_cost', 'batch_size', 'estimated_cost', 'estimated_weight', 'recommended_stock'] as $n) {
                $table->decimal($n, 16, 4)->nullable();
            }
            $table->boolean('rec_spare')->nullable();
            $table->boolean('heat_no_req')->nullable();
            $table->boolean('automation')->nullable();
            $table->boolean('used_in_bom')->nullable();
            $table->string('bom_number', 40)->nullable();
            $table->string('part_status', 20)->nullable();
            $table->string('inactive_reason', 255)->nullable();
            $audit($table);
            $table->index('part_code');
            $table->index('mat_code');
        });

        foreach (['bom_tree_items' => 'tree_no', 'bom_cluster_items' => 'cluster_no'] as $name => $no) { // PartnumberTreeMaster, PartnumberClusterMaster
            Schema::create($name, function (Blueprint $table) use ($audit, $no, $name) {
                $table->id();
                $table->string($no, 60);
                $table->string('parent_part_number', 60)->nullable();
                $table->string('child_part_number', 60);
                $table->integer('order_by')->default(0);
                $table->decimal('qty', 14, 4)->nullable();
                $table->string('part_type', 20)->nullable();
                $table->integer('lead_days')->nullable();
                $table->integer('calc_lead_days')->nullable();
                if ($name === 'bom_tree_items') {
                    $table->decimal('total_qty_required', 14, 4)->nullable();
                    $table->boolean('created_by_bom')->nullable();
                } else {
                    $table->boolean('rec_spare')->nullable();
                }
                $audit($table, false);
                $table->unique([$no, 'order_by', 'child_part_number'], "{$name}_unique");
                $table->index('parent_part_number');
                $table->index('child_part_number');
            });
        }
    }

    public function down(): void
    {
        foreach (['bom_cluster_items', 'bom_tree_items', 'bom_part_numbers', 'bom_batch_codes', 'bom_material_codes', 'bom_part_codes', 'bom_reference_values'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

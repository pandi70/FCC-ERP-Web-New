<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Engineering changes (desktop ECR, ECOdocument, ECOdocumentPage2, VB6 DeviationAuthorizationRequest). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bom_ecos', function (Blueprint $table) {
            $table->id();
            $table->string('eco_no', 15)->unique();
            $table->string('eco_type', 1)->default('A');
            // Request (ECR)
            $table->unsignedTinyInteger('doc_type')->nullable();
            $table->string('part_reference', 60)->nullable();
            $table->string('doc_no', 60)->nullable()->index();
            $table->unsignedSmallInteger('issue_no')->default(0);
            $table->string('request_text', 500);
            $table->boolean('interchangeable')->nullable();
            $table->string('requested_by_code', 20)->nullable();
            $table->date('requested_on');
            $table->string('decided_by_code', 20)->nullable();
            $table->date('accepted_on')->nullable();
            $table->date('rejected_on')->nullable();
            $table->unsignedTinyInteger('rejection_reason')->nullable();
            // ECO
            $table->unsignedTinyInteger('change_category')->nullable();
            $table->string('change_text', 500)->nullable();
            $table->boolean('impact_supplied')->nullable();
            $table->boolean('customer_approval')->nullable();
            $table->boolean('impact_top_part')->nullable();
            $table->decimal('inventory_value', 14, 2)->nullable();
            $table->decimal('rework_cost', 14, 2)->nullable();
            $table->decimal('scrap_value', 14, 2)->nullable();
            $table->string('eco_by_code', 20)->nullable();
            $table->dateTime('eco_at')->nullable();
            $table->boolean('issued')->default(false);                 // issued for approval
            $table->string('returned_by_code', 20)->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->string('approved_by_code', 20)->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedSmallInteger('new_issue_no')->nullable();
            $table->string('short_closed_by_code', 20)->nullable();
            $table->dateTime('short_closed_at')->nullable();
            $table->string('verified_by_code', 20)->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->string('verification_remarks', 300)->nullable();
            $table->boolean('implemented')->nullable();
            // Change management (what to do with stock in the pipeline)
            $table->string('cm_by_code', 20)->nullable();
            $table->boolean('cm_issued')->default(false);
            $table->string('cm_approved_by_code', 20)->nullable();
            $table->dateTime('cm_approved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('bom_eco_codes', function (Blueprint $table) {
            $table->id();
            $table->string('eco_no', 15)->index();
            $table->string('code', 60);
            $table->string('description', 200)->nullable();
            $table->boolean('shipped_recall')->default(false);
            $table->unique(['eco_no', 'code']);
        });
        Schema::create('bom_eco_dispositions', function (Blueprint $table) {
            $table->id();
            $table->string('eco_no', 15)->index();
            $table->string('part_number', 60);
            foreach (['uo', 'ui', 'stock', 'wip', 'fg'] as $stage) {
                $table->decimal("{$stage}_qty", 14, 3)->default(0);
                $table->unsignedTinyInteger("{$stage}_action")->nullable();
            }
            $table->unique(['eco_no', 'part_number']);
        });
        Schema::create('bom_dars', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('unit');
            $table->string('dar_no', 15)->unique();
            $table->date('dar_date');
            $table->string('po_no', 20);
            $table->string('part_number', 60);
            $table->string('trace_no', 60)->nullable();
            $table->decimal('qty', 14, 3);
            $table->string('ncr_no', 30)->nullable();
            $table->string('grn_ref', 20)->nullable();
            $table->string('deviation', 500);
            $table->string('submitted_by_code', 20)->nullable();
            foreach ([1, 2] as $n) {
                $table->boolean("approved{$n}")->nullable();
                $table->string("approved{$n}_by_code", 20)->nullable();
                $table->date("approved{$n}_on")->nullable();
                $table->string("remarks{$n}", 300)->nullable();
            }
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['bom_dars', 'bom_eco_dispositions', 'bom_eco_codes', 'bom_ecos'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

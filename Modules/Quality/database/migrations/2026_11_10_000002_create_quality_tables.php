<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Goods Acceptance Note data (desktop grnqadetails, GRNQCstatus, GRNRegister, QCstatusoption, GRNQCDelayreason). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qc_status_options', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 50);
            $table->boolean('for_grn')->default(false);
        });

        Schema::create('qc_delay_reasons', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 100);
        });

        // Each save of the GAN keeps what was decided, when and by whom
        Schema::create('qc_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grn_id')->constrained('str_grns')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->date('inspected_on')->nullable();
            $table->string('inspected_by_code', 20)->nullable();
            foreach (['accepted', 'quarantine', 'quarantine_accepted', 'conditional', 'rework', 'rejected', 'scrap', 'nrdc'] as $qty) {
                $table->decimal("qty_{$qty}", 14, 3)->default(0);
            }
            $table->timestamps();
            $table->index(['grn_id', 'line_no']);
        });

        Schema::create('qc_status_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grn_id')->constrained('str_grns')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->unsignedSmallInteger('sno')->default(1);
            $table->string('batch_no', 40)->nullable();
            $table->unsignedSmallInteger('option_id')->nullable();
            $table->decimal('qty', 14, 3)->default(1);
            $table->json('issues')->nullable();
            $table->timestamps();
            $table->index(['grn_id', 'line_no']);
        });

        Schema::create('qc_register_entries', function (Blueprint $table) {
            $table->id();
            $table->string('grn_no', 20)->index();
            $table->unsignedSmallInteger('line_no');
            $table->unsignedSmallInteger('sno')->default(1);
            $table->string('casting_no', 40)->nullable();
            $table->string('heat_no', 40)->nullable();
            foreach (['mpi_lpi', 'rt', 'rt_film_box', 'ut', 'others', 'pmi', 'sample', 'reviewed_by'] as $text) {
                $table->string($text, 60)->nullable();
            }
            $table->date('pmi_date')->nullable();
            $table->string('qa_remarks', 500)->nullable();
            $table->unsignedTinyInteger('accepted')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['qc_register_entries', 'qc_status_entries', 'qc_inspections', 'qc_delay_reasons', 'qc_status_options'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Certificate of Conformity (old COCMaster, COCdetails). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qc_cocs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('unit');
            $table->string('coc_no', 20)->unique();
            $table->date('coc_date');
            $table->unsignedTinyInteger('coc_type'); // 1 = EN 10204 type 2.1, 2 = type 2.2
            $table->string('wo_no', 30);
            $table->string('serial_no', 40);
            $table->string('customer', 150)->nullable();
            $table->string('project', 150)->nullable();
            $table->string('customer_po', 100)->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('qc_coc_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coc_id')->constrained('qc_cocs')->cascadeOnDelete();
            $table->unsignedInteger('sno');
            $table->string('serial_no', 40);
            $table->string('part_number', 60);
            $table->decimal('qty', 14, 3);
            $table->string('heat_no', 60)->default('NA');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qc_coc_lines');
        Schema::dropIfExists('qc_cocs');
    }
};

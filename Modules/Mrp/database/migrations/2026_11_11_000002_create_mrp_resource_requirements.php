<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Resource requirements raised on work orders (desktop BOMERResourceRequirements): a second source of MRP demand. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mrp_resource_requirements', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('wo_no', 20);
            $table->string('serial_no', 40);
            $table->string('part_number', 60);
            $table->decimal('qty', 12, 3)->default(0);
            $table->decimal('received_qty', 12, 3)->default(0);
            $table->unsignedTinyInteger('status')->default(0); // 4 approved
            $table->date('required_on')->nullable();
            $table->string('part_type', 2)->nullable();
            $table->string('part_name', 40)->nullable();
            $table->timestamps();
            $table->index('serial_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mrp_resource_requirements');
    }
};

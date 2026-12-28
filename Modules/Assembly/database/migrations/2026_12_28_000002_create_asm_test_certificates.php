<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Valve test certificate (plan step 2b, C# Production VTC_ValveTestCertificateMaster + VTC_AdditionalTestingDoc). The test
 * values themselves are the running card's; the certificate adds its number and the additional inspection / testing checks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asm_test_certificates', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('vtc_no', 50)->unique();     // VTC/<WO>/001
            $table->date('vtc_date');
            $table->string('wo_no', 30);
            $table->string('serial_no', 40)->unique();
            $table->string('card_no', 10);
            $table->json('checks')->nullable();         // name plate, dimension, visual, weight, paint => ref_doc, result
            $table->string('created_by_code', 20)->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->index('wo_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asm_test_certificates');
    }
};

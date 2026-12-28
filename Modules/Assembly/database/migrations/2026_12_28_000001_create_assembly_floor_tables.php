<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assembly floor (plan step 2a): the assembly running card (C# Production ARC_* tables, one card per valve serial)
 * and the assembly WIP details (desktop Assembly_Testdetails, Assembly_Testdetails_valveprime).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asm_running_cards', function (Blueprint $table) { // ARC_AssemblyRunningCardMaster + the ARC_* tabs
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('card_no', 10)->unique();          // financial year yy + 5 digits
            $table->date('card_date');
            $table->string('wo_no', 30);
            $table->string('serial_no', 40)->unique();
            $table->json('data')->nullable();                 // tabs: material, fat, position, functional, valve_paint, act_paint
            $table->string('valve_calibration_by', 20)->nullable(); // ARC_FunctionalTests.ValveCalibrationby
            $table->date('valve_calibration_on')->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->index('wo_no');
        });

        Schema::create('asm_wip_details', function (Blueprint $table) { // Assembly_Testdetails
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('wo_no', 30);
            $table->string('serial_no', 40)->unique();
            $table->boolean('receipt')->default(false);
            $table->date('receipt_on')->nullable();
            $table->string('technician_by', 20)->nullable();
            $table->date('technician_on')->nullable();
            $table->boolean('act_paint_na')->default(false);  // Paintingva_NA
            $table->string('act_paint_by', 20)->nullable();
            $table->date('act_paint_on')->nullable();
            $table->boolean('valve_paint_na')->default(false); // Paintingv_NA
            $table->string('valve_paint_by', 20)->nullable();
            $table->date('valve_paint_on')->nullable();
            $table->unsignedInteger('valve_primer_id')->nullable(); // lookup valve_primer (Valveprimemaster)
            $table->date('valve_primer_on')->nullable();
            // Read from old rows only: the desktop stopped entering these when the running card took them over.
            $table->json('old_stages')->nullable();          // hydro, VA assembly, accessories, inspection, TPI status
            $table->string('remarks', 300)->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->index('wo_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asm_wip_details');
        Schema::dropIfExists('asm_running_cards');
    }
};

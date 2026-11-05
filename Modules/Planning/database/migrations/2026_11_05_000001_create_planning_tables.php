<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Manufacturing schedule of a work order (desktop crandorderentryplan, tables
| PlnManufacturingSchedule / PlnManufacturingScheduleDraft). One schedule per work
| order and one row per serial number. The draft and released copies of the desktop
| are one table here with a status: draft -> saved -> released (amend goes back to draft).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('draft');            // draft | saved | released
            $table->unsignedSmallInteger('issue_no')->default(0);       // PlanOutputIssue, +1 on each release
            $table->text('remarks')->nullable();
            $table->foreignId('saved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('saved_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('manufacturing_schedule_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manufacturing_schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_order_line_id')->constrained()->cascadeOnDelete();
            $table->date('po_receipt_date')->nullable();               // OrderReceiptDt
            $table->json('days')->nullable();                           // milestone code => days (config planning milestones)
            $table->date('ms1_date')->nullable();                       // SpecRelDtMS1
            $table->date('ms2_date')->nullable();                       // EDtoOrderRelDtMS2
            $table->date('ms3_date')->nullable();                       // DOVerifAndRelDtMS3
            $table->date('ms4a_date')->nullable();                      // KitIssueDtMS4A  (forward)
            $table->date('ms4b_date')->nullable();                      // MS4BC           (reverse from ex-works)
            $table->string('kit_lot', 10)->nullable();                  // KitIssueLot
            $table->date('ms4bm_date')->nullable();                     // MS4B            (kit issue date given per lot)
            $table->date('ms4c_date')->nullable();                      // MS4C            (revised)
            $table->date('ms5b_date')->nullable();                      // MS5B
            $table->date('ms5c_date')->nullable();                      // MS5C
            $table->date('ms6b_date')->nullable();                      // MS6BC
            $table->string('shipment_lot', 10)->nullable();             // ShipmentLot
            $table->date('ms6bm_date')->nullable();                     // MS6B            (shipment date given per lot)
            $table->date('ms6c_date')->nullable();                      // MS6C
            $table->date('exworks_date')->nullable();                   // ContractualDeliveryDt (CR ex-works date)
            $table->date('cdd')->nullable();                            // DeliveryDtbasedonFwdPlan (CR CDD)
            $table->unsignedSmallInteger('total_lead_weeks')->nullable();
            $table->timestamps();
            $table->unique(['manufacturing_schedule_id', 'work_order_line_id'], 'schedule_line_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_schedule_lines');
        Schema::dropIfExists('manufacturing_schedules');
    }
};

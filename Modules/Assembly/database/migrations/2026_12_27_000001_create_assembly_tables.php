<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Assembly Inspection Request, Assembly Acceptance Note (Quality, Stores) and the TPI schedule (desktop Airaanfrml, TPISchedule). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('str_issue_orders', function (Blueprint $table) {
            $table->decimal('acc_qty', 12, 3)->default(0)->after('comp_qty');        // ISSOrder.accqty
            $table->decimal('ret_qty', 12, 3)->default(0)->after('acc_qty');         // ISSOrder.retqty + retqty1
            $table->decimal('store_recd_qty', 12, 3)->default(0)->after('ret_qty');  // ISSOrder.storerecdqty
        });
        Schema::table('mrp_serials', function (Blueprint $table) {
            $table->decimal('fg_qty', 12, 3)->default(0)->after('issued_qty');       // WODetails.SpareIssQty as the AAN sets it
            $table->decimal('despatch_qty', 12, 3)->default(0)->after('fg_qty');     // WODetails.despatchqty
        });

        Schema::create('asm_aans', function (Blueprint $table) { // Aan, AanV1inspdetail, AANARCdetails, AANcertificationpack, Aantraceability
            $table->id();
            $table->unsignedTinyInteger('unit')->index();
            $table->string('aan_no', 20)->unique();
            $table->date('aan_date');
            $table->string('iss_no', 20)->index();
            $table->string('wo_no', 20)->nullable();
            $table->string('serial_no', 40)->nullable()->index();
            $table->string('part_number', 60)->nullable();
            $table->decimal('qty_recd', 12, 3);
            $table->string('raised_by_code', 20)->nullable();
            $table->string('assembled_by_code', 20)->nullable();
            $table->date('assembled_on')->nullable();
            $table->string('tested_by_code', 20)->nullable();
            $table->date('tested_on')->nullable();
            $table->unsignedInteger('delay_reason_id')->nullable();
            $table->string('act_serial_no', 40)->nullable();
            $table->decimal('act_test_pressure', 10, 2)->nullable();
            $table->string('act_instrument', 100)->nullable();
            $table->string('act_result', 200)->nullable();
            $table->string('act_allowed_leak', 100)->nullable();
            $table->string('act_time', 20)->nullable();
            // Initial inspection (Quality)
            $table->decimal('init_acc_qty', 12, 3)->nullable();
            $table->decimal('init_ret_qty', 12, 3)->nullable();
            $table->string('init_by_code', 20)->nullable();
            $table->date('init_on')->nullable();
            $table->json('init_checks')->nullable();          // qc, sales, assembly, engineering
            // Final inspection after TPI (Quality)
            $table->decimal('qty_acc', 12, 3)->nullable();
            $table->decimal('qty_ret', 12, 3)->nullable();
            $table->string('final_by_code', 20)->nullable();
            $table->date('final_on')->nullable();
            $table->json('final_checks')->nullable();
            $table->string('traceability', 200)->nullable();
            $table->string('qa_remarks', 300)->nullable();
            $table->boolean('cert_pack')->default(false);
            $table->string('cert_pack_by_code', 20)->nullable();
            $table->date('cert_pack_on')->nullable();
            // Stores
            $table->decimal('store_recd_qty', 12, 3)->nullable();
            $table->string('store_by_code', 20)->nullable();
            $table->date('store_on')->nullable();
            $table->string('old_no', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('asm_tpi_orders', function (Blueprint $table) { // TPIschedulemaster
            $table->id();
            $table->string('wo_no', 20)->unique();
            $table->boolean('applicable')->default(true);
            $table->string('agency', 100)->nullable();
            $table->string('remarks', 300)->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('asm_tpi_serials', function (Blueprint $table) { // TPIscheduledetails
            $table->id();
            $table->string('wo_no', 20)->index();
            $table->string('serial_no', 40)->unique();
            $table->string('status', 12)->default('Scheduled');   // Scheduled, Completed, Failed, Cancelled
            $table->json('stages')->nullable();                     // stage => [planned, done]
            $table->boolean('sales_confirmed')->default(false);
            $table->string('fail_reason', 200)->nullable();
            $table->string('remarks', 300)->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asm_tpi_serials');
        Schema::dropIfExists('asm_tpi_orders');
        Schema::dropIfExists('asm_aans');
        Schema::table('mrp_serials', fn (Blueprint $table) => $table->dropColumn(['fg_qty', 'despatch_qty']));
        Schema::table('str_issue_orders', fn (Blueprint $table) => $table->dropColumn(['acc_qty', 'ret_qty', 'store_recd_qty']));
    }
};

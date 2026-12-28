<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Product Release (desktop "10.Product Release"): shipment lots, MS-6C reschedules, FG-to-ship days, despatches from the old invoices. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rel_fg_ship_days', function (Blueprint $table) { // SHI_FGtoShipDays (keyed on the old WO prefix; here the WO type code)
            $table->id();
            $table->string('wo_type_code', 6)->unique();
            $table->unsignedSmallInteger('fg_to_pack')->default(0);
            $table->unsignedSmallInteger('pack_to_ship')->default(0);
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('rel_shipment_lots', function (Blueprint $table) { // SHI_ShipmentLot
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('wo_no', 20)->index();
            $table->string('serial_no', 40)->unique();
            $table->unsignedInteger('lot_no');
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('rel_ms6c_reschedules', function (Blueprint $table) { // SHI_MS6CRescheduleDate
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('wo_no', 20)->index();
            $table->string('serial_no', 40)->unique();
            $table->date('ms6c_date');
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
        });

        // Invoice lines of the old VB6 invoicing (invoice, invoicedetails less salesretdetails), imported read-only until invoicing moves.
        Schema::create('rel_despatches', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('invoice_no', 30);
            $table->unsignedInteger('item_no');
            $table->date('invoice_date')->nullable();
            $table->date('shipment_date')->nullable();
            $table->string('are_no', 40)->nullable();
            $table->string('wo_no', 20)->nullable()->index();
            $table->string('serial_no', 40)->nullable()->index();
            $table->decimal('qty', 12, 3)->default(0);
            $table->decimal('returned_qty', 12, 3)->default(0);
            $table->timestamps();
            $table->unique(['invoice_no', 'item_no']);
        });

        Schema::table('ppc_schedule_dates', function (Blueprint $table) { // PlnManufacturingSchedule.ShipmentMS6
            $table->integer('shipment_days')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('ppc_schedule_dates', fn (Blueprint $table) => $table->dropColumn('shipment_days'));
        foreach (['rel_despatches', 'rel_ms6c_reschedules', 'rel_shipment_lots', 'rel_fg_ship_days'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

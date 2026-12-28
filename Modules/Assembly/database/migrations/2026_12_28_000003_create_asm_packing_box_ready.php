<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Packing box ready (plan step 2c, desktop Plan menu Packingboxready): who readied the packing box of a valve serial, and when. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asm_packing_box_ready', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('unit')->default(1);
            $table->string('wo_no', 30);
            $table->string('serial_no', 40)->unique();
            $table->string('ready_by', 20);
            $table->date('ready_on');
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->index('wo_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asm_packing_box_ready');
    }
};

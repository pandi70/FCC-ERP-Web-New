<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Document number counters (customer code, quote no, WO no, OA no ...).
     * Replaces the Last* columns of the desktop Preferences table and MAX+1 lookups.
     */
    public function up(): void
    {
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50);
            $table->unsignedTinyInteger('unit')->default(0); // 0 = shared by all units
            $table->string('prefix', 20)->default('');
            $table->unsignedBigInteger('next_value')->default(1);
            $table->unsignedTinyInteger('padding')->default(0);
            $table->timestamps();

            $table->unique(['key', 'unit']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('number_sequences');
    }
};

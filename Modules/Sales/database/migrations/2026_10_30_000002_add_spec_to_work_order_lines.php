<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Valve spec values from the Valve_Spec upload sheet, one set per serial number
 * (legacy specsheetvalues / specsheetadditionalvalues), keyed by the sheet's column header.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order_lines', function (Blueprint $table) {
            $table->json('spec')->nullable()->after('trim_material');
            $table->string('spec_rev', 10)->nullable()->after('spec');
            $table->string('body_material', 100)->nullable()->change();
            $table->string('trim_material', 100)->nullable()->change();
            $table->string('rating', 20)->nullable()->change();
            $table->string('model', 30)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('work_order_lines', function (Blueprint $table) {
            $table->dropColumn(['spec', 'spec_rev']);
        });
    }
};

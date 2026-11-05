<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Desktop "Direct P part" POs: the supplier buys the raw material, so the PO prints each line's raw material
 * part numbers (POMpartdirect, from the BOM tree) and the weight-based rate (POPartDetails.Weight, Rateperkg).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pur_orders', function (Blueprint $table) {
            $table->boolean('direct_p_part')->default(false)->after('premium_po');
        });
        Schema::table('pur_order_lines', function (Blueprint $table) {
            $table->json('rm_part_numbers')->nullable()->after('uom');
            $table->decimal('weight', 12, 4)->nullable()->after('rm_part_numbers');
            $table->decimal('rate_per_kg', 12, 2)->nullable()->after('weight');
        });
    }

    public function down(): void
    {
        Schema::table('pur_order_lines', function (Blueprint $table) {
            $table->dropColumn(['rm_part_numbers', 'weight', 'rate_per_kg']);
        });
        Schema::table('pur_orders', function (Blueprint $table) {
            $table->dropColumn('direct_p_part');
        });
    }
};

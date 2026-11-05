<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Price verification sheet values per serial number (legacy WOAddDetails:
 * MarkupcostBO, MarkupCostMfg, ExworksUnpacked, ExpGrossMargin; WODetails: despatchmode, Valvealongwithspare).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order_lines', function (Blueprint $table) {
            $table->string('despatch_mode', 15)->nullable()->after('ship_to_code');      // Mode of Shipment
            $table->boolean('valve_with_spares')->default(false)->after('despatch_mode');
            $table->decimal('markup_cost_bo', 14, 2)->nullable()->after('markup_bo_pct');
            $table->decimal('markup_cost_mfg', 14, 2)->nullable()->after('markup_mfg_pct');
            $table->decimal('exworks_unpacked', 15, 2)->nullable()->after('agency_commission_pct');
            $table->decimal('exp_gross_margin', 7, 2)->nullable()->after('exworks_unpacked');
        });
    }

    public function down(): void
    {
        Schema::table('work_order_lines', function (Blueprint $table) {
            $table->dropColumn(['despatch_mode', 'valve_with_spares', 'markup_cost_bo', 'markup_cost_mfg', 'exworks_unpacked', 'exp_gross_margin']);
        });
    }
};

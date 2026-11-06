<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pur_orders', function (Blueprint $table) {
            $table->string('shop_order_no', 20)->nullable()->index()->after('po_for'); // old soorderno
        });
        // What goes to the sub-contractor for each part made (old POSubDCPartDetails). Keyed on the base PO so it survives amendments.
        Schema::create('pur_order_sub_materials', function (Blueprint $table) {
            $table->id();
            $table->string('base_no', 20)->index();
            $table->string('output_part', 60);
            $table->string('input_part', 60);
            $table->decimal('qty', 14, 3);
            $table->decimal('unit_value', 14, 4)->default(0);
            $table->decimal('sent_qty', 14, 3)->default(0);
            $table->decimal('returned_qty', 14, 3)->default(0);
            $table->unique(['base_no', 'output_part', 'input_part'], 'pur_order_sub_materials_key');
        });
        Schema::table('ms_shop_orders', function (Blueprint $table) {
            $table->decimal('sc_dc_qty', 14, 3)->default(0)->after('sc_po_qty');
            $table->decimal('sc_ret_dc_qty', 14, 3)->default(0)->after('sc_dc_qty');
        });
    }

    public function down(): void
    {
        Schema::table('ms_shop_orders', fn (Blueprint $table) => $table->dropColumn(['sc_dc_qty', 'sc_ret_dc_qty']));
        Schema::dropIfExists('pur_order_sub_materials');
        Schema::table('pur_orders', fn (Blueprint $table) => $table->dropColumn('shop_order_no'));
    }
};

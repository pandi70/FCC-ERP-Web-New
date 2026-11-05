<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Date of a PO amendment (desktop POMaster.PoAmendDate); the amendment keeps the original PO date. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pur_orders', function (Blueprint $table) {
            $table->date('amended_on')->nullable()->after('amendment_no');
        });
    }

    public function down(): void
    {
        Schema::table('pur_orders', function (Blueprint $table) {
            $table->dropColumn('amended_on');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Employee code of the PO approver (desktop Pur_POApprovalStatus.Approvedby), for POs approved before the web ERP. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pur_orders', function (Blueprint $table) {
            $table->string('approved_by_code', 20)->nullable()->after('approved_by');
        });
    }

    public function down(): void
    {
        Schema::table('pur_orders', function (Blueprint $table) {
            $table->dropColumn('approved_by_code');
        });
    }
};

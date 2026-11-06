<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Old CSublevelno: an assembly order takes only the first level of an automation tree
        Schema::table('bom_assembly_cluster_lines', function (Blueprint $table) {
            $table->unsignedSmallInteger('sub_level')->default(1)->after('part_type');
        });
    }

    public function down(): void
    {
        Schema::table('bom_assembly_cluster_lines', fn (Blueprint $table) => $table->dropColumn('sub_level'));
    }
};

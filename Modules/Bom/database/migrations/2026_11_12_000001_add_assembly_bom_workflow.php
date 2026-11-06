<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Assembly BOM workflow: draft, checking, released by Engineering, live for MRP once Planning releases it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bom_assemblies', function (Blueprint $table) {
            $table->string('stage', 12)->default('draft')->after('process_status')->index();
            $table->string('old_bom_no', 20)->nullable()->after('bom_no');
            $table->string('tag_no', 60)->nullable()->after('serial_no');
            $table->string('remarks', 500)->nullable();
            $table->string('return_reason', 300)->nullable();
            $table->string('issued_by_code', 20)->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->string('released_by_code', 20)->nullable();
            $table->dateTime('released_at')->nullable();
            $table->dateTime('planned_at')->nullable();
        });
        Schema::table('bom_assembly_lines', function (Blueprint $table) {
            $table->string('section', 2)->nullable()->after('sno'); // A body/bonnet, B trim, C actuator, D accessories, E fittings
        });
        DB::table('bom_assemblies')->where('status', 2)->whereIn('process_status', [2, 3, 5, 6, 7])->update(['stage' => 'live']);
        DB::table('bom_assemblies')->where('status', 2)->where('process_status', 4)->update(['stage' => 'superseded']);
    }

    public function down(): void
    {
        Schema::table('bom_assembly_lines', fn (Blueprint $table) => $table->dropColumn('section'));
        Schema::table('bom_assemblies', fn (Blueprint $table) => $table->dropColumn(['stage', 'old_bom_no', 'tag_no', 'remarks', 'return_reason', 'issued_by_code', 'issued_at', 'released_by_code', 'released_at', 'planned_at']));
    }
};

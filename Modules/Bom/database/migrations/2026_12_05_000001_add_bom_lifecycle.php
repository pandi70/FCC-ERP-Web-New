<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** BOM lifecycle (desktop BOMAmendHoldOptions, BOMSpares, BOMMaster progress ticks): amendment type and category, hold, spare BOMs, history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bom_assemblies', function (Blueprint $table) {
            $table->string('amend_type', 1)->nullable()->after('old_bom_no');      // A: old BOM stays live until this one is released; B: old BOM stops at once
            $table->string('amend_category', 4)->nullable()->after('amend_type');
            $table->boolean('spare')->default(false)->after('automation');
            $table->dateTime('held_at')->nullable();
            $table->string('held_by_code', 20)->nullable();
            $table->unsignedSmallInteger('held_from_status')->nullable();         // the serial's status before the hold, given back when it ends
            foreach (['done_body', 'done_trim', 'done_actuator', 'done_accessories'] as $column) {
                $table->boolean($column)->default(false);                      // desktop BOM progress status per section
            }
        });
        Schema::create('bom_amendment_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 4)->unique();
            $table->string('description', 60);
            $table->timestamps();
        });
        // Desktop BOMAmendmentcategory
        foreach (['1' => 'Change in customer requirement', '2' => 'Updation by internal customer', '3' => 'Supplier feedback', '5' => 'BOM Error', '6' => 'Partial Release', '7' => 'Engg Improvement'] as $code => $name) {
            DB::table('bom_amendment_categories')->insert(['code' => (string) $code, 'description' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::create('bom_events', function (Blueprint $table) {
            $table->id();
            $table->string('bom_no', 20)->index();
            $table->string('event', 20);                                         // issued, returned, released, planned, amended, held, spare
            $table->string('by_code', 20)->nullable();
            $table->dateTime('at');
            $table->string('note', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_events');
        Schema::dropIfExists('bom_amendment_categories');
        Schema::table('bom_assemblies', fn (Blueprint $table) => $table->dropColumn(['amend_type', 'amend_category', 'spare', 'held_at', 'held_by_code', 'held_from_status', 'done_body', 'done_trim', 'done_actuator', 'done_accessories']));
    }
};

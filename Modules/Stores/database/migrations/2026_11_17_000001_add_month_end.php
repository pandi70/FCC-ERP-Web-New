<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Month end: what each closed month held (old StockLedger, ratemasterledger, WIP and quarantine registers). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('str_stock', function (Blueprint $table) {
            $table->date('last_moved_on')->nullable()->after('non_moving'); // last receipt or issue before the opening balance
        });
        Schema::create('str_month_closings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('unit');
            $table->date('month');
            $table->timestamp('stock_closed_at')->nullable();
            $table->string('stock_closed_by_code', 20)->nullable();
            $table->unsignedInteger('parts')->default(0);
            $table->unsignedInteger('non_moving_parts')->default(0);
            $table->timestamp('value_closed_at')->nullable();
            $table->string('value_closed_by_code', 20)->nullable();
            $table->decimal('closing_value', 18, 2)->default(0);
            $table->timestamps();
            $table->unique(['unit', 'month']);
        });
        Schema::create('str_month_stock', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('unit');
            $table->date('month');
            $table->string('part_number', 60);
            $table->decimal('opening', 14, 3)->default(0);
            $table->decimal('receipts', 14, 3)->default(0);
            $table->decimal('issues', 14, 3)->default(0);
            $table->decimal('closing', 14, 3)->default(0);
            $table->decimal('opening_rate', 16, 4)->default(0);
            $table->decimal('unit_value', 16, 4)->default(0); // weighted average cost, set by the value closing
            $table->decimal('value', 18, 2)->default(0);
            $table->boolean('non_moving')->default(false);
            $table->unique(['unit', 'month', 'part_number']);
        });
        Schema::create('str_month_registers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('unit');
            $table->date('month');
            $table->string('register', 20);
            $table->string('ref_no', 40)->nullable();
            $table->date('ref_date')->nullable();
            $table->string('party', 150)->nullable();
            $table->string('part_number', 60);
            $table->string('input_part', 60)->nullable();
            $table->decimal('qty', 14, 3)->default(0);
            $table->decimal('sub_qty', 14, 3)->default(0);
            $table->decimal('unit_value', 16, 4)->default(0);
            $table->index(['unit', 'month', 'register']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('str_month_registers');
        Schema::dropIfExists('str_month_stock');
        Schema::dropIfExists('str_month_closings');
        Schema::table('str_stock', fn (Blueprint $table) => $table->dropColumn('last_moved_on'));
    }
};

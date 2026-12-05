<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| BOM step 3: the standard tables (old MasterTableComponent A-codes, one old table each: BOMGlBody, BOMGlPlug ...),
| trim material designations (sgnewbomsch.TrimMaterialDesginationMaster) and the standard cost book (BOMStdCostMaster).
| Each standard table's parameters and part columns are listed in config/std_tables.php, so one row table holds them all.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bom_std_rows', function (Blueprint $table) {
            $table->id();
            $table->string('table_code', 8);
            $table->unsignedInteger('std_no');                 // old StdNo, numbered per table
            $table->unsignedTinyInteger('category')->default(0);  // BOM_Auto_PartCategory: 0 Std, 1 Spl ...
            $table->unsignedTinyInteger('part_status')->default(1); // 1 Active, 2 Inactive, 3 Obsolete, 4 Archived
            $table->boolean('temp_flag')->default(false);      // made under "generate temporary code"
            $table->json('params');                            // selection parameters, keyed as in config/std_tables.php
            $table->json('parts');                             // part field => {code, qty}
            $table->string('signature', 600);                  // the parameters in a fixed order, to find duplicates
            $table->string('remarks', 500)->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['table_code', 'std_no']);
            $table->index(['table_code', 'signature']);
        });

        Schema::create('bom_trim_suffixes', function (Blueprint $table) { // TrimMatlDesignationSuffix
            $table->id();
            $table->string('suffix', 5)->default('');
            $table->boolean('nace')->default(false);
            $table->boolean('soft_seat')->default(false);
            $table->boolean('firesafe')->default(false);
            $table->boolean('laminated')->nullable();
        });

        Schema::create('bom_trim_designations', function (Blueprint $table) {
            $table->id();
            $table->string('designation', 30)->unique();
            $table->unsignedTinyInteger('std_spl')->default(0);
            $table->string('product_series', 4);
            $table->string('construction', 10)->nullable();
            $table->string('trim_type', 10)->nullable();
            $table->string('plug_moc', 10)->nullable();
            $table->string('logic_no', 10);
            $table->string('suffix', 6)->nullable();
            $table->string('plug_stem_con', 10)->nullable();
            $table->boolean('nace')->default(false);
            $table->boolean('soft_seat')->default(false);
            $table->boolean('firesafe')->default(false);
            $table->boolean('laminated')->default(false);
            $table->string('matl_form_combination', 10)->nullable();
            $table->json('materials')->nullable();             // filler, stem, cage, seat, shaft materials, special process
            $table->json('components')->nullable();            // plug assembly, plug head, seat, cage ... => material / part code
            $table->string('ga_num', 20)->nullable();
            $table->unsignedTinyInteger('part_status')->default(1);
            $table->string('remarks', 500)->nullable();
            $table->string('spl_remarks', 500)->nullable();
            $table->unsignedInteger('old_sno')->nullable()->unique();
            $table->string('created_by_code', 20)->nullable();
            $table->date('entered_on')->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->index(['product_series', 'construction']);
        });

        Schema::create('bom_std_costs', function (Blueprint $table) { // BOMStdCostMaster
            $table->id();
            $table->string('valve_size', 10);
            $table->string('rating', 20);
            $table->string('seat_bore', 10)->default('');
            $table->string('trim_type', 30)->default('');
            $table->string('balancing', 30)->default('');
            $table->string('body_style', 30)->default('');
            foreach (['wcb', 'cf8m', 'lcb', 'a4', 'a6'] as $material) {
                $table->decimal("cost_{$material}", 14, 3)->nullable();
            }
            $table->string('created_by_code', 20)->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['valve_size', 'rating', 'seat_bore', 'trim_type', 'balancing', 'body_style'], 'bom_std_costs_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_std_costs');
        Schema::dropIfExists('bom_trim_designations');
        Schema::dropIfExists('bom_trim_suffixes');
        Schema::dropIfExists('bom_std_rows');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Values of all simple lookup lists (config/lookups.php in the Core module).
     * legacy_id is the numeric id the desktop ERP stored in work orders and
     * contract reviews, so imported transactions still point to the right value.
     */
    public function up(): void
    {
        Schema::create('lookup_values', function (Blueprint $table) {
            $table->id();
            $table->string('list', 50);
            $table->unsignedInteger('legacy_id');
            $table->string('name', 255);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['list', 'legacy_id']);
            $table->index(['list', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lookup_values');
    }
};

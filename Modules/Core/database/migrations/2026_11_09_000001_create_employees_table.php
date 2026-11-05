<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Employee master (desktop SVMASTER.EmployeeT): name, designation and email shown on documents, keyed by employee code. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('empcode', 10)->unique();
            $table->string('name', 60);
            $table->string('designation', 60)->nullable();
            $table->string('department', 60)->nullable();
            $table->string('email', 80)->nullable();
            $table->string('mobile', 15)->nullable();
            $table->boolean('resigned')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};

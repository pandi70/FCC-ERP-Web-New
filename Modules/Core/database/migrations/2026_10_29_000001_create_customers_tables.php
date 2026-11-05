<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Customer master. Legacy source: SVMASTER.dbo.customermaster and customercontactmaster.
     * The old pre-GST tax fields (TNGST, CST, TIN, ECC, Range, Division) were no longer
     * saved by the desktop ERP and are intentionally not carried over.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();          // legacy customercode (4-digit, zero padded)
            $table->string('company_name', 200);
            $table->string('address1', 255)->nullable();
            $table->string('address2', 255)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state', 80)->nullable();
            $table->string('pincode', 15)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('phone1', 40)->nullable();
            $table->string('phone2', 40)->nullable();
            $table->string('fax', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 150)->nullable();
            $table->string('category', 60)->nullable();
            $table->string('pan', 10)->nullable();
            $table->string('gst', 15)->nullable();
            $table->date('customer_since')->nullable();
            $table->string('legacy_date', 30)->nullable();  // original cusDate text when it could not be read as a date
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('company_name');
            $table->index('gst');
        });

        Schema::create('customer_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('designation', 120)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_contacts');
        Schema::dropIfExists('customers');
    }
};

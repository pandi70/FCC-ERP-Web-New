<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Purchase (desktop "06.Purchase"). Old tables: VendorMaster + Vendorotherdetails +
| VendorBankMaster + Pur_SupplierMOV (suppliers), VendorContactMaster (contacts),
| VenInvPartMaster (supplier prices), POMaster + PONotes + Pur_POApprovalStatus (orders),
| POPartdetails (order lines).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pur_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();                 // vendorcode: first letter of the name + running no. (A001)
            $table->string('name', 150);
            $table->string('address', 255)->nullable();
            $table->string('city', 60)->nullable();
            $table->string('state', 60)->nullable();
            $table->string('country', 40)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('mobile', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 150)->nullable();
            // Classification and status
            $table->string('classification', 15)->default('general'); // general | critical | non_critical
            $table->string('status', 10)->default('active');          // active | holiday | blocked (Venactivestatus)
            $table->boolean('is_approved')->default(false);           // Approvedsupplier
            $table->boolean('is_inactive')->default(false);           // Inactivesupplier
            $table->decimal('min_order_value', 14, 2)->nullable();    // Pur_SupplierMOV
            $table->boolean('end_user_details_required')->default(false);
            $table->string('scope', 255)->nullable();                 // Vendorscope
            $table->date('last_audit_date')->nullable();
            // Statutory
            $table->string('gst_no', 20)->nullable();
            $table->string('pan_no', 12)->nullable();
            $table->string('cin_no', 25)->nullable();
            $table->string('hsn_code', 20)->nullable();
            // Default commercial terms for its POs (Vendorotherdetails)
            $table->unsignedInteger('price_basis_id')->nullable();    // lookup price_basis
            $table->string('price_basis_location', 40)->nullable();
            $table->unsignedInteger('payment_terms_id')->nullable();  // lookup payment_terms
            $table->unsignedInteger('insurance_id')->nullable();      // lookup misc_expense
            $table->unsignedInteger('freight_id')->nullable();
            $table->unsignedInteger('packing_id')->nullable();
            $table->string('freight_forwarder', 60)->nullable();
            $table->string('despatch_instruction', 150)->nullable();
            $table->string('special_instruction', 150)->nullable();
            $table->string('place_of_delivery', 60)->nullable();
            $table->decimal('cgst', 5, 2)->nullable();
            $table->decimal('sgst', 5, 2)->nullable();
            $table->decimal('igst', 5, 2)->nullable();
            // Bank (VendorBankMaster)
            $table->string('bank_name', 100)->nullable();
            $table->string('account_no', 40)->nullable();
            $table->string('account_type', 30)->nullable();
            $table->string('ifsc_code', 20)->nullable();
            $table->string('swift_code', 20)->nullable();
            $table->string('bank_address', 255)->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('pur_supplier_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('pur_suppliers')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('designation', 100)->nullable();
            $table->string('mobile', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('pur_supplier_prices', function (Blueprint $table) { // VenInvPartMaster
            $table->id();
            $table->foreignId('supplier_id')->constrained('pur_suppliers')->cascadeOnDelete();
            $table->string('part_number', 60);
            $table->decimal('unit_price', 16, 4)->default(0);       // venPrice
            $table->decimal('mc_price', 16, 4)->nullable();         // machining price
            $table->decimal('hss_price', 16, 4)->nullable();        // high sea sale price
            $table->decimal('rate_per_kg', 16, 4)->nullable();
            $table->decimal('weight', 14, 4)->nullable();
            $table->unsignedInteger('currency_id')->nullable();     // lookup currency
            $table->string('pattern_no', 40)->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->unsignedSmallInteger('pouring_lead_days')->nullable();
            $table->unsignedSmallInteger('transit_lead_days')->nullable();
            $table->date('effective_from')->nullable();             // wefdate
            $table->string('quote_ref', 50)->nullable();
            $table->date('quote_date')->nullable();
            $table->date('valid_till')->nullable();
            $table->string('updated_by_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['supplier_id', 'part_number']);         // "Already Partnumber Mapped With Selected Vendor"
            $table->index('part_number');
        });

        Schema::create('pur_orders', function (Blueprint $table) { // POMaster
            $table->id();
            $table->unsignedTinyInteger('unit');
            $table->string('po_no', 16)->unique();                   // PYY99999T[-NN]
            $table->string('base_no', 12);                          // without the amendment suffix
            $table->unsignedTinyInteger('amendment_no')->default(0);
            $table->date('po_date');
            $table->unsignedTinyInteger('po_type');                 // config purchase.po_types
            $table->string('po_for', 12)->default('components');
            $table->string('nature_of_purchase', 40)->nullable();
            $table->foreignId('supplier_id')->constrained('pur_suppliers');
            $table->string('quote_ref', 50);
            $table->date('quote_date')->nullable();
            $table->unsignedInteger('currency_id');
            // Ship to
            $table->string('ship_company', 100);
            $table->string('ship_address1', 120);
            $table->string('ship_address2', 120);
            $table->string('ship_city', 50);
            $table->string('ship_state', 50);
            $table->string('ship_pincode', 10);
            $table->string('ship_country', 40);
            // Commercial terms
            $table->unsignedInteger('price_basis_id')->nullable();
            $table->string('price_basis_location', 40)->nullable();
            $table->unsignedInteger('payment_terms_id')->nullable();
            $table->unsignedInteger('insurance_id')->nullable();
            $table->unsignedInteger('freight_id')->nullable();
            $table->decimal('freight_value', 14, 2)->nullable();
            $table->unsignedInteger('packing_id')->nullable();
            $table->decimal('packing_value', 14, 2)->nullable();
            $table->string('freight_forwarder', 60)->nullable();
            $table->string('despatch_instruction', 150)->nullable();
            $table->string('special_instruction', 150)->nullable();
            $table->string('place_of_delivery', 60)->nullable();
            $table->string('mode_of_transport', 40)->nullable();
            $table->string('test_certificate', 60)->nullable();
            $table->decimal('cgst', 5, 2)->default(0);
            $table->decimal('sgst', 5, 2)->default(0);
            $table->decimal('igst', 5, 2)->default(0);
            $table->decimal('tcs', 5, 3)->default(0);
            $table->text('notes')->nullable();                      // PONotes
            // Flags
            $table->boolean('development')->default(false);
            $table->boolean('sample_order')->default(false);        // first article
            $table->boolean('new_product_development')->default(false);
            $table->boolean('premium_po')->default(false);
            $table->decimal('total_value', 16, 2)->default(0);      // POTotal, before tax
            // Status: open -> amended (replaced by its amendment) | closed | cancelled
            $table->string('status', 10)->default('open');
            // Approval (Pur_POApprovalStatus): requested -> approved -> sent (PO downloaded)
            $table->string('approval_status', 10)->default('requested');
            $table->text('amend_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->string('created_by_code', 20)->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();
            $table->index(['unit', 'status', 'approval_status']);
            $table->index('base_no');
        });

        Schema::create('pur_order_lines', function (Blueprint $table) { // POPartdetails
            $table->id();
            $table->foreignId('order_id')->constrained('pur_orders')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');                 // PartSNo
            $table->string('part_number', 60);
            $table->string('description', 255)->nullable();
            $table->string('uom', 20)->nullable();
            $table->decimal('qty', 14, 3);
            $table->decimal('unit_value', 16, 4);
            $table->decimal('total_value', 16, 2);
            $table->date('due_date');
            $table->decimal('received_qty', 14, 3)->default(0);
            $table->date('supplier_date')->nullable();               // POSupplierDate (supplier OA)
            $table->string('oa_no', 20)->nullable();
            $table->date('oa_date')->nullable();
            $table->timestamps();
            $table->index('part_number');
        });
    }

    public function down(): void
    {
        foreach (['pur_order_lines', 'pur_orders', 'pur_supplier_prices', 'pur_supplier_contacts', 'pur_suppliers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

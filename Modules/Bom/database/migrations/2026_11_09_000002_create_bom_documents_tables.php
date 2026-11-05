<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference documents (drawings, specifications) the part, material and batch codes point to
 * (desktop BOMDocumentMaster, BOMDocumentMasterhistory, BOMDocumentSupplDocsMaster).
 * Printed on the PO as Annexure-2 with the issue in force on the PO date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bom_documents', function (Blueprint $table) {
            $table->id();
            $table->string('ref_document', 50)->unique();
            $table->unsignedSmallInteger('issue_no')->default(0);   // current issue
            $table->string('description', 150)->nullable();
            $table->unsignedTinyInteger('status')->default(0);      // RefDocStatus: 0 draft, >0 released
            $table->dateTime('available_on')->nullable();           // DocAvailableDt: first issue in force from
            $table->timestamps();
        });

        // One row per superseded issue: issue N was revised on revised_on, so issue N+1 is in force from then
        Schema::create('bom_document_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('ref_document', 50)->index();
            $table->unsignedSmallInteger('issue_no');
            $table->dateTime('revised_on')->nullable();
            $table->unique(['ref_document', 'issue_no']);
        });

        // Further documents that always go with a document
        Schema::create('bom_document_supplements', function (Blueprint $table) {
            $table->id();
            $table->string('ref_document', 50)->index();
            $table->string('supplement', 50);
            $table->unique(['ref_document', 'supplement']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_document_supplements');
        Schema::dropIfExists('bom_document_revisions');
        Schema::dropIfExists('bom_documents');
    }
};

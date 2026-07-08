<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 4 « Tiers » — Documents du tiers (table dédiée). Chaque pièce (registre de commerce, attestation
 * fiscale/sociale, statuts, pièce d'identité, pouvoir…) porte son type, son numéro, ses dates
 * d'émission/expiration, sa version, son niveau de confidentialité, son empreinte et sa référence GED.
 * Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('third_party_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('third_party_id');
            $table->string('doc_type', 40);            // registre_commerce | attestation_fiscale | …
            $table->string('label')->nullable();
            $table->string('number', 120)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('status', 20)->default('valid'); // valid | expiring | expired | pending
            $table->unsignedInteger('version')->default(1);
            $table->string('confidentiality', 20)->default('internal');
            $table->uuid('document_id')->nullable();    // référence GED (Document)
            $table->string('sha256', 128)->nullable();  // empreinte numérique
            $table->string('original_name')->nullable();
            $table->uuid('uploaded_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['third_party_id', 'doc_type']);
            $table->index(['status', 'expiry_date']);
            $table->foreign('third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
            $table->foreign('document_id')->references('id')->on('documents')->nullOnDelete();
            $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_documents');
    }
};

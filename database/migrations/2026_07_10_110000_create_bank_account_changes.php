<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 3 « Paiement » — HISTORISATION & WORKFLOW RENFORCÉ des coordonnées bancaires (table dédiée).
 *
 * Toute modification des coordonnées bancaires d'un tiers doit suivre un circuit contrôlé : demande
 * (ancienne → nouvelle valeur), justificatif, contrôle indépendant (SoD demandeur ≠ approbateur),
 * validation, date d'effet et historique. Cette table conserve la trace de chaque changement — clé
 * du dispositif anti-fraude (« compte bancaire récemment modifié »). Migration additive/réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_account_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('third_party_id');
            $table->uuid('third_party_bank_account_id')->nullable();
            $table->string('field', 40)->default('iban_or_account'); // champ modifié
            $table->string('old_value')->nullable();
            $table->string('new_value')->nullable();
            $table->string('justification')->nullable();
            $table->string('status', 20)->default('requested');  // requested | approved | rejected
            $table->uuid('requested_by')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->uuid('approved_by')->nullable();             // contrôle indépendant (SoD)
            $table->timestamp('approved_at')->nullable();
            $table->date('effective_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['third_party_id', 'status']);
            $table->foreign('third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
            $table->foreign('third_party_bank_account_id')->references('id')->on('third_party_bank_accounts')->nullOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_account_changes');
    }
};

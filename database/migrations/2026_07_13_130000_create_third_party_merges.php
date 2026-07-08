<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 5 « Tiers » — Traçabilité des FUSIONS de doublons (table dédiée). Conserve, pour chaque fusion,
 * la fiche principale conservée, la fiche absorbée (archivée), le motif, le décompte des relations
 * redirigées et l'auteur. Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('third_party_merges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('primary_third_party_id');    // fiche conservée
            $table->uuid('merged_third_party_id');      // fiche absorbée (archivée)
            $table->string('reason');
            $table->json('relations_moved')->nullable(); // décompte par table
            $table->uuid('performed_by')->nullable();
            $table->timestamp('performed_at')->nullable();
            $table->timestamps();

            $table->index('primary_third_party_id');
            $table->foreign('primary_third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
            $table->foreign('merged_third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
            $table->foreign('performed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_merges');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 3 « État de Besoins » — Lignes riches & imputation.
 *
 * Migration ADDITIVE et RÉVERSIBLE :
 *  - `budget_line_id` : imputation budgétaire AU NIVEAU LIGNE (nullable). Une ligne sans
 *    imputation propre hérite de l'imputation d'en-tête du besoin lors de l'engagement.
 *    nullOnDelete : la suppression d'une ligne budgétaire dénoue l'imputation sans détruire la ligne.
 *  - `unit_of_measure` : unité (unité, lot, forfait, jour, mois, km…) pour un chiffrage lisible.
 *
 * Aucune donnée existante n'est supprimée. down() retire strictement ce qui est ajouté ici.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('need_lines', function (Blueprint $table) {
            $table->uuid('budget_line_id')->nullable()->after('need_id');
            $table->string('unit_of_measure', 30)->nullable()->after('item_type');
        });

        Schema::table('need_lines', function (Blueprint $table) {
            $table->foreign('budget_line_id')->references('id')->on('budget_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('need_lines', function (Blueprint $table) {
            $table->dropForeign(['budget_line_id']);
            $table->dropColumn(['budget_line_id', 'unit_of_measure']);
        });
    }
};

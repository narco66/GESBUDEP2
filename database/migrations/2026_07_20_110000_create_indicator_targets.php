<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Suivi » — Lot 3. Ajoute la table des CIBLES d'indicateur (§7.2) : jusqu'ici un indicateur
 * ne portait qu'une valeur de référence (`baseline_value`) sans cible, rendant le TAUX DE RÉALISATION
 * incalculable. `indicator_targets` datte des cibles (annuelle/périodique) par indicateur et par
 * exercice, ce qui permet de calculer réalisé/cible. Migration additive et réversible ; n'altère aucune
 * donnée existante.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indicator_targets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('indicator_id');
            $table->uuid('exercise_id')->nullable();
            $table->string('period_label')->default('Cible annuelle'); // annuelle | T1..T4 | S1/S2 …
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->decimal('target_value', 18, 4);
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->index(['indicator_id', 'exercise_id']);
            $table->foreign('indicator_id')->references('id')->on('indicators')->cascadeOnDelete();
            $table->foreign('exercise_id')->references('id')->on('exercises')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indicator_targets');
    }
};

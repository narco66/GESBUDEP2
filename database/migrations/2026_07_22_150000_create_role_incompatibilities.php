<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rôles/habilitations CEEAC — Lot 6. Matrice des INCOMPATIBILITÉS de rôles (§29) : séparation des
 * fonctions au niveau de l'ATTRIBUTION/AFFECTATION (et non plus seulement à l'action). Une incompatibilité
 * peut être portée par une paire de rôles précis (`kind=role`) ou par une paire de FILIÈRES (`kind=category`
 * : ex. Contrôle financier ≠ Comptabilité), ce qui couvre tous les rôles des deux filières sans énumérer
 * chaque paire. `applies_to` restreint le contexte du contrôle (cumul / délégation / intérim / signature /
 * tout). Complète — sans le remplacer — le mécanisme `sod_conflicts` (cumul à l'action). Additive/réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_incompatibilities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 12)->default('role');       // role | category
            $table->string('ref_a');                            // nom de rôle ou filière (ordonné a<b)
            $table->string('ref_b');
            $table->string('incompatibility_type', 20)->default('absolute'); // absolute|functional|conditional
            $table->string('applies_to', 20)->default('all');   // all|cumulation|delegation|acting|signature
            $table->string('reason')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['kind', 'ref_a', 'ref_b', 'applies_to']);
            $table->index(['kind', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_incompatibilities');
    }
};

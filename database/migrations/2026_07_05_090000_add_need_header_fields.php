<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refonte « Expression de besoin » — champs d'en-tête complémentaires (formulaire opérationnel).
 *
 * Migration ADDITIVE et RÉVERSIBLE : trois colonnes nullable, sans impact sur les données
 * existantes (elles restent nulles pour les besoins déjà enregistrés).
 *  - desired_date : date souhaitée de mise à disposition ;
 *  - beneficiary  : bénéficiaire / unité concernée (texte libre) ;
 *  - observations : observations générales du besoin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('needs', function (Blueprint $table) {
            $table->date('desired_date')->nullable()->after('priority');
            $table->string('beneficiary', 255)->nullable()->after('desired_date');
            $table->text('observations')->nullable()->after('justification');
        });
    }

    public function down(): void
    {
        Schema::table('needs', function (Blueprint $table) {
            $table->dropColumn(['desired_date', 'beneficiary', 'observations']);
        });
    }
};

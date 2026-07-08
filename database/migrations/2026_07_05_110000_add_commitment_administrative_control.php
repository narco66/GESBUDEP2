<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 3 « Engagement » — Composante administrative & contrôle budgétaire distinct.
 *
 * Migration ADDITIVE et RÉVERSIBLE :
 *  - `authority_id` / `administrative_at` : autorité compétente et horodatage de la DÉCISION
 *    ADMINISTRATIVE (engagement administratif, distinct des composantes juridique et comptable) ;
 *  - `budget_controlled_by` / `budget_controlled_at` : traçabilité du CONTRÔLE BUDGÉTAIRE, acte
 *    du responsable budgétaire distinct du visa du contrôleur financier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commitments', function (Blueprint $table) {
            $table->uuid('authority_id')->nullable()->after('validated_by');
            $table->timestamp('administrative_at')->nullable()->after('acquisition_mode');
            $table->uuid('budget_controlled_by')->nullable()->after('administrative_at');
            $table->timestamp('budget_controlled_at')->nullable()->after('budget_controlled_by');
        });

        Schema::table('commitments', function (Blueprint $table) {
            $table->foreign('authority_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('budget_controlled_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commitments', function (Blueprint $table) {
            $table->dropForeign(['authority_id']);
            $table->dropForeign(['budget_controlled_by']);
            $table->dropColumn(['authority_id', 'administrative_at', 'budget_controlled_by', 'budget_controlled_at']);
        });
    }
};

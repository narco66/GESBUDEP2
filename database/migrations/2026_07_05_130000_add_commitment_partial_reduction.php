<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 5 « Engagement » — Engagements partiels/complémentaires & réductions/dégagements.
 *
 * Migration ADDITIVE et RÉVERSIBLE : aucune donnée existante altérée. Les engagements
 * existants restent « initial » avec reduced_amount = 0 (net engagé = total_amount inchangé).
 * Retour arrière : down() supprime FK + colonnes, sans perte sur les colonnes historiques.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commitments', function (Blueprint $table) {
            // Chaînage partiel/complémentaire : rattachement à l'engagement initial.
            $table->uuid('parent_commitment_id')->nullable()->after('need_id');
            $table->string('engagement_kind', 20)->default('initial')->after('engagement_type');

            // Réduction / dégagement (le total_amount reste immuable ; le net = total − reduced).
            $table->decimal('reduced_amount', 20, 4)->default(0)->after('net_amount');
            $table->timestamp('reduced_at')->nullable()->after('reduced_amount');
            $table->uuid('reduced_by')->nullable()->after('reduced_at');
            $table->text('reduction_reason')->nullable()->after('reduced_by');

            $table->foreign('parent_commitment_id')->references('id')->on('commitments')->nullOnDelete();
            $table->foreign('reduced_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commitments', function (Blueprint $table) {
            $table->dropForeign(['parent_commitment_id']);
            $table->dropForeign(['reduced_by']);
            $table->dropColumn([
                'parent_commitment_id', 'engagement_kind',
                'reduced_amount', 'reduced_at', 'reduced_by', 'reduction_reason',
            ]);
        });
    }
};

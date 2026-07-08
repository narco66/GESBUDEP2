<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 1 « État de Besoins » — Fondations données.
 *
 * Migration ADDITIVE et RÉVERSIBLE (aucune donnée existante n'est supprimée) :
 *  - intégrité référentielle sur les rattachements PAP / ligne budgétaire (nullOnDelete :
 *    la suppression d'un item PAP ou d'une ligne budgétaire dénoue le besoin sans le détruire) ;
 *  - jalons temporels du cycle de vie (soumission / approbation) + traçabilité du valideur ;
 *  - étape courante du workflow et compteur de version (verrouillage optimiste ultérieur) ;
 *  - suppression logique des lignes de besoin (conservation de l'historique des modifications).
 *
 * Rollback : down() retire uniquement les FK et colonnes ajoutées ici, restaurant l'état
 * antérieur exact du schéma. Les données des colonnes préexistantes restent intactes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('needs', function (Blueprint $table) {
            // Jalons du cycle de vie (nullable : les besoins existants ne sont pas rétro-datés).
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->timestamp('approved_at')->nullable()->after('submitted_at');
            $table->uuid('validated_by')->nullable()->after('approved_at');
            $table->string('current_step', 60)->nullable()->after('validated_by');
            $table->unsignedInteger('version')->default(1)->after('current_step');
        });

        // FK ajoutées séparément : les colonnes existent déjà, on ne fait qu'attacher la contrainte.
        Schema::table('needs', function (Blueprint $table) {
            $table->foreign('pap_item_id')->references('id')->on('pap_items')->nullOnDelete();
            $table->foreign('budget_line_id')->references('id')->on('budget_lines')->nullOnDelete();
            $table->foreign('validated_by')->references('id')->on('users')->nullOnDelete();
        });

        // Suppression logique des lignes (aucune ligne n'est supprimée physiquement désormais).
        Schema::table('need_lines', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('need_lines', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('needs', function (Blueprint $table) {
            $table->dropForeign(['pap_item_id']);
            $table->dropForeign(['budget_line_id']);
            $table->dropForeign(['validated_by']);
        });

        Schema::table('needs', function (Blueprint $table) {
            $table->dropColumn([
                'submitted_at',
                'approved_at',
                'validated_by',
                'current_step',
                'version',
            ]);
        });
    }
};

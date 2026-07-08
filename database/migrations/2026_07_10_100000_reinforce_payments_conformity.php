<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 1 « Paiement » — Fondations de conformité (colonnes additives, réversibles).
 *
 * Enrichit la table `payments` pour : (1) conserver les liens de traçabilité de toute la chaîne
 * (besoin → engagement → liquidation → ordonnancement → mandat), afin d'éviter les ressaisies et
 * garantir la remontée jusqu'au besoin ; (2) supporter le versionnage (régularisation) via parent +
 * version ; (3) porter le type de paiement et les acteurs/dates du futur workflow. Aucune donnée
 * existante n'est supprimée ; toutes les colonnes sont nullables/à défaut sûr.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Liens de traçabilité de la chaîne de la dépense (reprise sans ressaisie).
            $table->uuid('need_id')->nullable()->after('payment_order_id');
            $table->uuid('commitment_id')->nullable()->after('need_id');
            $table->uuid('liquidation_id')->nullable()->after('commitment_id');
            $table->uuid('payment_mandate_id')->nullable()->after('liquidation_id');

            // Versionnage (régularisation d'un paiement rejeté/erroné) : original conservé + nouvelle version.
            $table->uuid('parent_payment_id')->nullable()->after('payment_mandate_id');
            $table->unsignedInteger('version')->default(1)->after('parent_payment_id');

            // Classification & pilotage du workflow.
            $table->string('payment_type', 30)->default('total')->after('version'); // total|partial|definitive|advance|withholding|reversal|regularization|collective
            $table->unsignedInteger('current_step')->nullable()->after('payment_type');
            $table->string('confidentiality', 20)->default('internal')->after('current_step');

            // Acteurs de la séparation des fonctions.
            $table->uuid('created_by')->nullable()->after('confidentiality');
            $table->uuid('manager_id')->nullable()->after('created_by');
            $table->uuid('accountant_id')->nullable()->after('manager_id');
            $table->uuid('validated_by')->nullable()->after('accountant_id');
            $table->uuid('executed_by')->nullable()->after('validated_by');

            // Jalons temporels du cycle de vie.
            $table->timestamp('submitted_at')->nullable()->after('executed_by');
            $table->timestamp('validated_at')->nullable()->after('submitted_at');
            $table->timestamp('executed_at')->nullable()->after('validated_at');
            $table->timestamp('cancelled_at')->nullable()->after('executed_at');

            $table->index(['status', 'exercise_id']);
            $table->index('parent_payment_id');

            $table->foreign('parent_payment_id')->references('id')->on('payments')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('manager_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('accountant_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('validated_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('executed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['parent_payment_id']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['manager_id']);
            $table->dropForeign(['accountant_id']);
            $table->dropForeign(['validated_by']);
            $table->dropForeign(['executed_by']);
            $table->dropIndex(['status', 'exercise_id']);
            $table->dropIndex(['parent_payment_id']);
            $table->dropColumn([
                'need_id', 'commitment_id', 'liquidation_id', 'payment_mandate_id',
                'parent_payment_id', 'version', 'payment_type', 'current_step', 'confidentiality',
                'created_by', 'manager_id', 'accountant_id', 'validated_by', 'executed_by',
                'submitted_at', 'validated_at', 'executed_at', 'cancelled_at',
            ]);
        });
    }
};

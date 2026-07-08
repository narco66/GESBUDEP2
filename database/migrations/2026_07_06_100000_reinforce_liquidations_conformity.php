<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 1 « Liquidation » — Fondations données de la mise en conformité.
 *
 * Migration ADDITIVE et RÉVERSIBLE : aucune colonne existante altérée, aucune donnée supprimée.
 * Ajoute les fondations attendues par la description cible (type de liquidation, versionnage, dates
 * de circuit, acteurs, décomposition financière détaillée, retenues détaillées, devise, service
 * fait, confidentialité, chaînage partiel/rectificatif). Les colonnes de montant existantes
 * (gross/taxes/deductions/penalties/advances/net) sont conservées telles quelles.
 *
 * Retour arrière : down() supprime FK + colonnes ajoutées, sans perte sur l'existant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('liquidations', function (Blueprint $table) {
            // Rattachements & chaînage.
            $table->uuid('need_id')->nullable()->after('commitment_id');
            $table->uuid('parent_liquidation_id')->nullable()->after('need_id'); // rectificative / complémentaire

            // Nature & cycle de vie.
            $table->string('liquidation_type', 30)->default('unique')->after('reference');
            $table->unsignedInteger('version')->default(1)->after('liquidation_type');
            $table->unsignedInteger('current_step')->default(1)->after('version');
            $table->string('confidentiality', 20)->default('internal')->after('current_step');

            // Acteurs (séparation des fonctions).
            $table->uuid('manager_id')->nullable()->after('created_by');
            $table->uuid('certified_by')->nullable()->after('manager_id');
            $table->uuid('validated_by')->nullable()->after('certified_by');
            $table->uuid('authority_id')->nullable()->after('validated_by');

            // Jalons de circuit.
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('certified_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('accounted_at')->nullable();
            $table->timestamp('transmitted_at')->nullable();

            // Décomposition financière détaillée (montants positifs, calcul serveur au Lot 5).
            $table->decimal('invoiced_amount', 20, 4)->default(0)->after('net_amount');   // montant facturé
            $table->decimal('eligible_amount', 20, 4)->default(0)->after('invoiced_amount'); // montant liquidable
            $table->decimal('accepted_amount', 20, 4)->default(0)->after('eligible_amount'); // montant accepté
            $table->decimal('rejected_amount', 20, 4)->default(0)->after('accepted_amount'); // montant rejeté
            // Retenues détaillées + avoirs/remises (le champ deductions_amount existant reste le cumul).
            $table->decimal('retention_guarantee', 20, 4)->default(0)->after('rejected_amount');
            $table->decimal('retention_fiscal', 20, 4)->default(0)->after('retention_guarantee');
            $table->decimal('retention_social', 20, 4)->default(0)->after('retention_fiscal');
            $table->decimal('credit_notes_amount', 20, 4)->default(0)->after('retention_social'); // avoirs
            $table->decimal('discounts_amount', 20, 4)->default(0)->after('credit_notes_amount');  // remises
            $table->decimal('exchange_rate', 20, 10)->default(1)->after('discounts_amount');

            // Service fait (constatation / certification — détaillé au Lot 3).
            $table->date('service_period_start')->nullable();
            $table->date('service_period_end')->nullable();
            $table->boolean('has_blocking_reserve')->default(false);

            $table->foreign('need_id')->references('id')->on('needs')->nullOnDelete();
            $table->foreign('parent_liquidation_id')->references('id')->on('liquidations')->nullOnDelete();
            $table->foreign('manager_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('certified_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('validated_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('authority_id')->references('id')->on('users')->nullOnDelete();

            $table->index(['exercise_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('liquidations', function (Blueprint $table) {
            $table->dropForeign(['need_id']);
            $table->dropForeign(['parent_liquidation_id']);
            $table->dropForeign(['manager_id']);
            $table->dropForeign(['certified_by']);
            $table->dropForeign(['validated_by']);
            $table->dropForeign(['authority_id']);
            $table->dropIndex(['exercise_id', 'status']);

            $table->dropColumn([
                'need_id', 'parent_liquidation_id', 'liquidation_type', 'version', 'current_step',
                'confidentiality', 'manager_id', 'certified_by', 'validated_by', 'authority_id',
                'submitted_at', 'certified_at', 'validated_at', 'accounted_at', 'transmitted_at',
                'invoiced_amount', 'eligible_amount', 'accepted_amount', 'rejected_amount',
                'retention_guarantee', 'retention_fiscal', 'retention_social', 'credit_notes_amount',
                'discounts_amount', 'exchange_rate',
                'service_period_start', 'service_period_end', 'has_blocking_reserve',
            ]);
        });
    }
};

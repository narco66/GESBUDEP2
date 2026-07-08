<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 1 « Ordonnancement » — Fondations données de la mise en conformité.
 *
 * Migration ADDITIVE et RÉVERSIBLE : aucune colonne existante altérée, aucune donnée supprimée.
 * Ajoute les fondations attendues (type, versionnage, chaînage partiel/rectificatif, décomposition
 * financière brut/retenues/net, snapshot bénéficiaire, données du mandat, acteurs, jalons de circuit,
 * confidentialité). La colonne existante `ordered_amount` est conservée telle quelle.
 *
 * Retour arrière : down() supprime FK + colonnes ajoutées, sans perte sur l'existant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_orders', function (Blueprint $table) {
            // Rattachements directs & chaînage (partiel / complémentaire / rectificatif / réémission).
            $table->uuid('need_id')->nullable()->after('liquidation_id');
            $table->uuid('commitment_id')->nullable()->after('need_id');
            $table->uuid('third_party_id')->nullable()->after('commitment_id');
            $table->uuid('parent_payment_order_id')->nullable()->after('third_party_id');

            // Nature & cycle de vie.
            $table->string('order_type', 30)->default('unique')->after('reference');
            $table->unsignedInteger('version')->default(1)->after('order_type');
            $table->unsignedInteger('current_step')->default(1)->after('version');
            $table->string('confidentiality', 20)->default('internal')->after('current_step');

            // Données du mandat.
            $table->string('mandate_number', 60)->nullable()->after('confidentiality');
            $table->date('mandate_date')->nullable()->after('mandate_number');

            // Décomposition financière (l'ordered_amount reste le net ordonnancé de la tranche).
            $table->decimal('gross_amount', 20, 4)->default(0)->after('ordered_amount');
            $table->decimal('withholdings_amount', 20, 4)->default(0)->after('gross_amount');
            $table->decimal('net_amount', 20, 4)->default(0)->after('withholdings_amount');
            $table->decimal('exchange_rate', 20, 10)->default(1)->after('net_amount');

            // Snapshot bénéficiaire (les coordonnées bancaires proviennent du référentiel des tiers).
            $table->string('beneficiary_name')->nullable()->after('exchange_rate');
            $table->string('beneficiary_account', 60)->nullable()->after('beneficiary_name');

            // Acteurs (séparation des fonctions ordonnateur / comptable).
            $table->uuid('manager_id')->nullable()->after('created_by');
            $table->uuid('controller_id')->nullable()->after('manager_id');
            $table->uuid('ordonnateur_id')->nullable()->after('controller_id');
            $table->uuid('signed_by')->nullable()->after('ordonnateur_id');
            $table->uuid('taken_charge_by')->nullable()->after('signed_by');

            // Jalons de circuit (transmitted_at existe déjà).
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('accounted_at')->nullable();
            $table->timestamp('taken_charge_at')->nullable();

            $table->foreign('need_id')->references('id')->on('needs')->nullOnDelete();
            $table->foreign('commitment_id')->references('id')->on('commitments')->nullOnDelete();
            $table->foreign('third_party_id')->references('id')->on('third_parties')->nullOnDelete();
            $table->foreign('parent_payment_order_id')->references('id')->on('payment_orders')->nullOnDelete();
            $table->foreign('manager_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('controller_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('ordonnateur_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('signed_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('taken_charge_by')->references('id')->on('users')->nullOnDelete();

            $table->index(['exercise_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('payment_orders', function (Blueprint $table) {
            $table->dropForeign(['need_id']);
            $table->dropForeign(['commitment_id']);
            $table->dropForeign(['third_party_id']);
            $table->dropForeign(['parent_payment_order_id']);
            $table->dropForeign(['manager_id']);
            $table->dropForeign(['controller_id']);
            $table->dropForeign(['ordonnateur_id']);
            $table->dropForeign(['signed_by']);
            $table->dropForeign(['taken_charge_by']);
            $table->dropIndex(['exercise_id', 'status']);

            $table->dropColumn([
                'need_id', 'commitment_id', 'third_party_id', 'parent_payment_order_id',
                'order_type', 'version', 'current_step', 'confidentiality',
                'mandate_number', 'mandate_date',
                'gross_amount', 'withholdings_amount', 'net_amount', 'exchange_rate',
                'beneficiary_name', 'beneficiary_account',
                'manager_id', 'controller_id', 'ordonnateur_id', 'signed_by', 'taken_charge_by',
                'submitted_at', 'approved_at', 'signed_at', 'accounted_at', 'taken_charge_at',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 1 « Engagement » — Fondations données.
 *
 * Migration ADDITIVE et RÉVERSIBLE (aucune donnée existante supprimée) enrichissant l'engagement
 * des attributs requis par le référentiel cible :
 *  - jalons du cycle de vie (soumission / approbation / date d'engagement) + version + gestionnaire
 *    + valideur + niveau de confidentialité ;
 *  - type d'engagement (marché, bon de commande, contrat…) et objet/mode d'acquisition ;
 *  - reprise du rattachement PAP du besoin d'origine ;
 *  - décomposition financière (HT / taxes / TTC / retenues / avances / remises / pénalités / net).
 *
 * Rollback : down() retire uniquement les FK et colonnes ajoutées ici.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commitments', function (Blueprint $table) {
            // Cycle de vie & gouvernance
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->timestamp('approved_at')->nullable()->after('submitted_at');
            $table->date('engaged_at')->nullable()->after('approved_at');
            $table->unsignedInteger('version')->default(1)->after('engaged_at');
            $table->uuid('manager_id')->nullable()->after('created_by');
            $table->uuid('validated_by')->nullable()->after('manager_id');
            $table->string('confidentiality', 30)->default('internal')->after('validated_by');

            // Nature de la dépense & objet
            $table->string('engagement_type', 40)->nullable()->after('commitment_type');
            $table->string('subject', 500)->nullable()->after('engagement_type');
            $table->text('description')->nullable()->after('subject');
            $table->string('acquisition_mode', 60)->nullable()->after('description');

            // Rattachement PAP (repris du besoin)
            $table->uuid('pap_item_id')->nullable()->after('need_id');
            $table->string('pap_status', 30)->nullable()->after('pap_item_id');

            // Décomposition financière (calculée côté serveur)
            $table->decimal('amount_ht', 20, 4)->default(0)->after('total_amount');
            $table->decimal('taxes_amount', 20, 4)->default(0)->after('amount_ht');
            $table->decimal('amount_ttc', 20, 4)->default(0)->after('taxes_amount');
            $table->decimal('deductions_amount', 20, 4)->default(0)->after('amount_ttc');
            $table->decimal('advances_amount', 20, 4)->default(0)->after('deductions_amount');
            $table->decimal('discounts_amount', 20, 4)->default(0)->after('advances_amount');
            $table->decimal('penalties_amount', 20, 4)->default(0)->after('discounts_amount');
            $table->decimal('net_amount', 20, 4)->default(0)->after('penalties_amount');
            $table->decimal('exchange_rate', 20, 6)->nullable()->after('net_amount');
        });

        Schema::table('commitments', function (Blueprint $table) {
            $table->foreign('manager_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('validated_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('pap_item_id')->references('id')->on('pap_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commitments', function (Blueprint $table) {
            $table->dropForeign(['manager_id']);
            $table->dropForeign(['validated_by']);
            $table->dropForeign(['pap_item_id']);
        });

        Schema::table('commitments', function (Blueprint $table) {
            $table->dropColumn([
                'submitted_at', 'approved_at', 'engaged_at', 'version', 'manager_id', 'validated_by', 'confidentiality',
                'engagement_type', 'subject', 'description', 'acquisition_mode',
                'pap_item_id', 'pap_status',
                'amount_ht', 'taxes_amount', 'amount_ttc', 'deductions_amount', 'advances_amount',
                'discounts_amount', 'penalties_amount', 'net_amount', 'exchange_rate',
            ]);
        });
    }
};

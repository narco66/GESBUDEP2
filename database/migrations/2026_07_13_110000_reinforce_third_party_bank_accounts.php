<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 3 « Tiers » — Coordonnées bancaires enrichies. Complète la table existante
 * `third_party_bank_accounts` (agence, pays, titulaire, n° de compte, SWIFT/BIC, codes banque/guichet,
 * clé RIB, dates d'effet/fin, justificatif). Colonnes additives/réversibles — aucune perte de données.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('third_party_bank_accounts', function (Blueprint $table) {
            $table->string('agency')->nullable()->after('bank_name');
            $table->string('country_code', 3)->nullable()->after('agency');
            $table->string('account_holder')->nullable()->after('country_code');
            $table->string('account_number', 60)->nullable()->after('account_holder');
            $table->string('swift_bic', 20)->nullable()->after('account_number');
            $table->string('bank_code', 20)->nullable()->after('swift_bic');
            $table->string('branch_code', 20)->nullable()->after('bank_code');
            $table->string('rib_key', 5)->nullable()->after('branch_code');
            $table->date('effective_date')->nullable()->after('rib_key');
            $table->date('end_date')->nullable()->after('effective_date');
            $table->string('justification_ref')->nullable()->after('end_date');
            $table->uuid('created_by')->nullable()->after('justification_ref');

            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('third_party_bank_accounts', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropColumn([
                'agency', 'country_code', 'account_holder', 'account_number', 'swift_bic',
                'bank_code', 'branch_code', 'rib_key', 'effective_date', 'end_date', 'justification_ref', 'created_by',
            ]);
        });
    }
};

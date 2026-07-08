<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 5 « Paiement » — RETENUES & REVERSEMENTS suivis séparément (table dédiée) + décomposition serveur.
 *
 * Chaque paiement porte, en lignes distinctes, les retenues (TVA, garantie, fiscale, sociale) au
 * prorata de la tranche réglée — suivies séparément avec leur organisme de reversement, leur compte et
 * leur statut, tout en restant liées au paiement (et au mandat) d'origine. Ajoute aussi au paiement la
 * décomposition calculée côté serveur (brut, retenues, taux de change, contre-valeur). Migration
 * additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_withholdings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payment_id');
            $table->string('code', 30);              // TVA | RG | RF | RS …
            $table->string('label');
            $table->decimal('base', 20, 4)->default(0);
            $table->decimal('rate', 8, 4)->default(0);
            $table->decimal('amount', 20, 4)->default(0);
            $table->string('reversal_beneficiary')->nullable(); // organisme bénéficiaire du reversement
            $table->string('account_code', 30)->nullable();
            $table->date('due_date')->nullable();
            $table->string('reversal_status', 20)->default('pending'); // pending | reversed
            $table->uuid('reversal_payment_id')->nullable();     // paiement de reversement éventuel
            $table->timestamps();

            $table->index(['payment_id', 'code']);
            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
            $table->foreign('reversal_payment_id')->references('id')->on('payments')->nullOnDelete();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('gross_amount', 20, 4)->nullable()->after('amount');
            $table->decimal('withholdings_amount', 20, 4)->nullable()->after('gross_amount');
            $table->decimal('exchange_rate', 18, 10)->default(1)->after('withholdings_amount');
            $table->decimal('counter_value_amount', 20, 4)->nullable()->after('exchange_rate');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['gross_amount', 'withholdings_amount', 'exchange_rate', 'counter_value_amount']);
        });

        Schema::dropIfExists('payment_withholdings');
    }
};

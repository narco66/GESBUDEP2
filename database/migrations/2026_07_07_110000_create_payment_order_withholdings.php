<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 3 « Ordonnancement » — Retenues & reversements repris de la liquidation, en LIGNES DISTINCTES
 * (chaque retenue peut avoir son bénéficiaire de reversement, son compte et son échéance, avec un
 * suivi de reversement séparé). Migration additive/réversible : nouvelle table uniquement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_order_withholdings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_order_id')->constrained('payment_orders')->cascadeOnDelete();
            $table->string('code', 30);              // TVA | RG | RF | RS …
            $table->string('label');
            $table->decimal('base', 20, 4)->default(0);
            $table->decimal('rate', 8, 4)->default(0);
            $table->decimal('amount', 20, 4)->default(0);
            $table->string('reversal_beneficiary')->nullable(); // organisme bénéficiaire du reversement
            $table->string('account_code', 30)->nullable();     // compte d'imputation
            $table->date('due_date')->nullable();
            $table->string('reversal_status', 20)->default('pending'); // pending | reversed
            $table->timestamps();

            $table->index(['payment_order_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_order_withholdings');
    }
};

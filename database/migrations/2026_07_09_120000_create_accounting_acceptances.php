<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 6 « Ordonnancement » — PRISE EN CHARGE COMPTABLE (table dédiée).
 *
 * Décision de l'Agent comptable, distincte de l'ordonnateur (séparation des fonctions), après
 * contrôle : prise en charge (ordre payable) ou rejet/retour motivé. Immuable une fois décidée.
 * Migration additive/réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_acceptances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payment_order_id');
            $table->uuid('mandate_batch_id')->nullable();
            $table->uuid('payment_mandate_id')->nullable();
            $table->string('reference', 40)->unique();          // PEC-2026-0001
            $table->string('decision', 20);                     // taken_charge | rejected | returned
            $table->decimal('amount', 18, 4)->default(0);
            $table->string('account_code', 30)->nullable();     // imputation comptable
            $table->uuid('accountant_id')->nullable();          // agent comptable décideur
            $table->timestamp('decided_at')->nullable();
            $table->text('reason')->nullable();                 // motif (rejet/retour)
            $table->timestamps();
            $table->softDeletes();

            $table->index(['payment_order_id', 'decision']);
            $table->foreign('payment_order_id')->references('id')->on('payment_orders')->cascadeOnDelete();
            $table->foreign('mandate_batch_id')->references('id')->on('mandate_batches')->nullOnDelete();
            $table->foreign('payment_mandate_id')->references('id')->on('payment_mandates')->nullOnDelete();
            $table->foreign('accountant_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_acceptances');
    }
};

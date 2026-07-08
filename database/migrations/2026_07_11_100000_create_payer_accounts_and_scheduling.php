<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 4 « Paiement » — TRÉSORERIE : référentiel des COMPTES PAYEURS de la Commission + programmation.
 *
 * Introduit une table dédiée `payer_accounts` (comptes bancaires/caisse/projet depuis lesquels la
 * Commission décaisse — distincts des comptes des tiers bénéficiaires), portant les soldes (comptable
 * et disponible), la devise, la source de financement et le plafond. Le système distingue ainsi la
 * disponibilité BUDGÉTAIRE (grand livre) de la disponibilité de TRÉSORERIE (solde du compte payeur).
 * Ajoute la programmation aux paiements (compte payeur, date programmée, échéance, priorité). Migration
 * additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payer_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('exercise_id')->nullable();
            $table->string('reference', 40)->unique();          // CPT-2026-0001
            $table->string('label');
            $table->string('account_type', 20)->default('bank'); // bank | cash | project | partner
            $table->string('bank_name')->nullable();
            $table->string('account_number', 60)->nullable();
            $table->uuid('currency_id')->nullable();
            $table->uuid('funding_source_id')->nullable();
            $table->decimal('book_balance', 20, 4)->default(0);      // solde comptable
            $table->decimal('available_balance', 20, 4)->default(0); // trésorerie disponible
            $table->decimal('ceiling_per_payment', 20, 4)->nullable(); // plafond par décaissement
            $table->string('status', 20)->default('active');    // active | suspended | closed
            $table->boolean('is_default')->default(false);
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'currency_id']);
            $table->foreign('exercise_id')->references('id')->on('exercises')->nullOnDelete();
            $table->foreign('currency_id')->references('id')->on('currencies')->nullOnDelete();
            $table->foreign('funding_source_id')->references('id')->on('funding_sources')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->uuid('payer_account_id')->nullable()->after('third_party_bank_account_id');
            $table->date('scheduled_date')->nullable()->after('payment_date');
            $table->date('due_date')->nullable()->after('scheduled_date');
            $table->string('priority', 20)->default('normal')->after('due_date'); // low | normal | high | urgent
            $table->uuid('programmed_by')->nullable()->after('priority');
            $table->timestamp('programmed_at')->nullable()->after('programmed_by');

            $table->index('payer_account_id');
            $table->foreign('payer_account_id')->references('id')->on('payer_accounts')->nullOnDelete();
            $table->foreign('programmed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['payer_account_id']);
            $table->dropForeign(['programmed_by']);
            $table->dropIndex(['payer_account_id']);
            $table->dropColumn(['payer_account_id', 'scheduled_date', 'due_date', 'priority', 'programmed_by', 'programmed_at']);
        });

        Schema::dropIfExists('payer_accounts');
    }
};

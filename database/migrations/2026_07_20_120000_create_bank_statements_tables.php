<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Rapprochement bancaire » — Lot 5. Jusqu'ici les paiements étaient rapprochés contre un
 * tableau transitoire de transactions (non persisté), rendant le rapprochement paiement↔banque non
 * auditable. Ces tables persistent les RELEVÉS bancaires (`bank_statements`) et leurs MOUVEMENTS
 * (`bank_movements`), avec leur état de rapprochement vers un paiement. Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->unique();           // REL-YYYY-NNNN
            $table->uuid('exercise_id')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('currency', 3)->default('XAF');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->decimal('opening_balance', 18, 2)->default(0);
            $table->decimal('closing_balance', 18, 2)->default(0);
            $table->string('source', 30)->default('import'); // import | mock | sync
            $table->string('status', 20)->default('imported'); // imported | reconciled
            $table->uuid('imported_by')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();

            $table->index(['exercise_id', 'status']);
            $table->foreign('exercise_id')->references('id')->on('exercises')->nullOnDelete();
            $table->foreign('imported_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('bank_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('bank_statement_id');
            $table->date('value_date')->nullable();
            $table->date('operation_date')->nullable();
            $table->string('label')->nullable();
            $table->string('bank_reference')->nullable();    // clé de rapprochement vers payments.bank_reference
            $table->decimal('amount', 18, 2);
            $table->string('direction', 10)->default('debit'); // debit | credit
            $table->string('currency', 3)->default('XAF');
            $table->uuid('matched_payment_id')->nullable();
            $table->string('match_status', 20)->default('unmatched'); // unmatched | matched | discrepancy
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();

            $table->index(['bank_statement_id', 'match_status']);
            $table->index('bank_reference');
            $table->foreign('bank_statement_id')->references('id')->on('bank_statements')->cascadeOnDelete();
            $table->foreign('matched_payment_id')->references('id')->on('payments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_movements');
        Schema::dropIfExists('bank_statements');
    }
};

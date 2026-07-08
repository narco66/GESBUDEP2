<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 6 « Paiement » — LOTS de paiement, SIGNATURE/CO-SIGNATURE bancaire et TRANSMISSION (tables
 * dédiées, décision de cadrage DSI).
 *
 * - `payment_batches` / `payment_batch_items` : regroupement de paiements validés (multi-mandats /
 *   multi-bénéficiaires) sur un même compte payeur et une même devise, pour signature et transmission.
 * - `bank_signatories` : référentiel des signataires bancaires habilités (compte, plafond, période,
 *   co-signature obligatoire).
 * - `payment_batch_signatures` : signatures/co-signatures apposées sur un lot (traçabilité + empreinte).
 * - `bank_transmissions` : transmission d'un lot à la banque avec CLÉ D'IDEMPOTENCE (anti double
 *   transmission), canal, référence fournisseur, statut et charge utile de la réponse.
 * Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('exercise_id');
            $table->string('reference', 40)->unique();          // LOT-2026-0001
            $table->date('batch_date');
            $table->uuid('payer_account_id')->nullable();
            $table->uuid('currency_id')->nullable();
            $table->decimal('total_amount', 20, 4)->default(0);
            $table->unsignedInteger('items_count')->default(0);
            // draft | in_signature | signed | transmitted | executed | partially_executed | rejected | closed
            $table->string('status', 30)->default('draft');
            $table->boolean('requires_cosign')->default(false);
            $table->uuid('created_by')->nullable();
            $table->uuid('signed_by')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->uuid('transmitted_by')->nullable();
            $table->timestamp('transmitted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['exercise_id', 'status']);
            $table->foreign('exercise_id')->references('id')->on('exercises')->cascadeOnDelete();
            $table->foreign('payer_account_id')->references('id')->on('payer_accounts')->nullOnDelete();
            $table->foreign('currency_id')->references('id')->on('currencies')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('signed_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('transmitted_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('payment_batch_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payment_batch_id');
            $table->uuid('payment_id');
            $table->decimal('amount', 20, 4)->default(0);
            $table->string('status', 20)->default('pending'); // pending | executed | rejected
            $table->timestamps();

            $table->unique(['payment_batch_id', 'payment_id']);
            $table->foreign('payment_batch_id')->references('id')->on('payment_batches')->cascadeOnDelete();
            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
        });

        Schema::create('bank_signatories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 40)->unique();          // SIGB-2026-0001
            $table->uuid('user_id');
            $table->uuid('payer_account_id')->nullable();        // null = tous les comptes
            $table->decimal('ceiling', 20, 4)->nullable();       // plafond de signature
            $table->uuid('currency_id')->nullable();
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->boolean('requires_cosign')->default(false);  // co-signature obligatoire
            $table->string('status', 20)->default('active');     // active | suspended | revoked
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'valid_from']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('payer_account_id')->references('id')->on('payer_accounts')->nullOnDelete();
            $table->foreign('currency_id')->references('id')->on('currencies')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('payment_batch_signatures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payment_batch_id');
            $table->uuid('bank_signatory_id')->nullable();
            $table->uuid('user_id');
            $table->unsignedInteger('sequence')->default(1);
            $table->timestamp('signed_at')->nullable();
            $table->string('signature_hash', 128)->nullable();
            $table->timestamps();

            $table->unique(['payment_batch_id', 'user_id']);
            $table->foreign('payment_batch_id')->references('id')->on('payment_batches')->cascadeOnDelete();
            $table->foreign('bank_signatory_id')->references('id')->on('bank_signatories')->nullOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('bank_transmissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payment_batch_id');
            $table->string('reference', 40)->unique();          // TRB-2026-0001
            $table->string('idempotency_key')->unique();        // anti double transmission
            $table->string('channel', 20)->default('api');      // api | file | portal | courier
            $table->string('provider', 40)->nullable();
            $table->string('provider_reference', 80)->nullable();
            $table->string('status', 20)->default('sent');      // sent | accepted | executed | rejected
            $table->uuid('transmitted_by')->nullable();
            $table->timestamp('transmitted_at')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['payment_batch_id', 'status']);
            $table->foreign('payment_batch_id')->references('id')->on('payment_batches')->cascadeOnDelete();
            $table->foreign('transmitted_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transmissions');
        Schema::dropIfExists('payment_batch_signatures');
        Schema::dropIfExists('bank_signatories');
        Schema::dropIfExists('payment_batch_items');
        Schema::dropIfExists('payment_batches');
    }
};

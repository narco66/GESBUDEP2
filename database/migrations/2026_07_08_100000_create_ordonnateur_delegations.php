<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 5 « Ordonnancement » — RÉFÉRENTIEL DE DÉLÉGATIONS D'ORDONNATEUR, daté et contrôlé à la signature.
 *
 * La spec exige que la signature du mandat soit couverte par un acte de délégation valide : un
 * ordonnateur (ou son suppléant) ne peut signer que dans les limites de sa délégation — plafond par
 * mandat, période de validité, structures couvertes. Ce référentiel matérialise ces délégations ;
 * PaymentMandateService les contrôle au moment de la signature. Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordonnateur_delegations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 40)->unique();          // DEL-2026-0001
            $table->uuid('user_id');                             // délégataire (ordonnateur)
            $table->uuid('deputy_user_id')->nullable();          // suppléant autorisé à signer
            $table->uuid('organization_unit_id')->nullable();    // périmètre couvert (null = global)
            $table->decimal('ceiling_amount', 18, 4)->nullable(); // plafond par mandat (null = illimité)
            $table->uuid('currency_id')->nullable();
            $table->string('decision_reference')->nullable();    // acte de délégation (référence)
            $table->date('valid_from');
            $table->date('valid_until')->nullable();             // null = sans terme
            $table->string('status', 20)->default('active');     // active | suspended | revoked
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'valid_from']);
            $table->index(['deputy_user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('deputy_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('organization_unit_id')->references('id')->on('organization_units')->nullOnDelete();
            $table->foreign('currency_id')->references('id')->on('currencies')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordonnateur_delegations');
    }
};

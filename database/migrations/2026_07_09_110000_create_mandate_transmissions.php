<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 6 « Ordonnancement » — TRANSMISSION du bordereau à l'Agent comptable (table dédiée).
 *
 * Matérialise l'acte de transmission d'un bordereau et son accusé de réception par le comptable :
 * qui transmet, quand, par quel canal, et qui reçoit. Trace la séparation ordonnateur/comptable.
 * Migration additive/réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mandate_transmissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('mandate_batch_id');
            $table->string('reference', 40)->unique();          // TRN-2026-0001
            $table->string('channel', 20)->default('internal'); // internal | courier | email
            $table->uuid('transmitted_by')->nullable();         // ordonnateur
            $table->timestamp('transmitted_at')->nullable();
            $table->uuid('received_by')->nullable();            // agent comptable (accusé de réception)
            $table->timestamp('received_at')->nullable();
            $table->string('status', 20)->default('sent');      // sent | acknowledged | returned
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['mandate_batch_id', 'status']);
            $table->foreign('mandate_batch_id')->references('id')->on('mandate_batches')->cascadeOnDelete();
            $table->foreign('transmitted_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('received_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mandate_transmissions');
    }
};

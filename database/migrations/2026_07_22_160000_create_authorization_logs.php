<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rôles/habilitations CEEAC — Lot 7. Journal des DÉCISIONS D'ACCÈS (§6) : chaque évaluation du moteur de
 * décision composite (permission effective + périmètre + plafond + délégation/intérim + incompatibilité +
 * SoD) est tracée — autorisée ou refusée, avec le motif. Journal en écriture seule (traçabilité). Migration
 * additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authorization_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('permission');
            $table->string('decision', 10);            // allowed | denied
            $table->string('reason', 40)->nullable();  // motif du refus (permission|scope_org|limit|…)
            $table->text('detail')->nullable();
            $table->string('entity_type')->nullable();
            $table->string('entity_id')->nullable();
            $table->string('operation', 30)->nullable();
            $table->decimal('amount', 18, 4)->nullable();
            $table->uuid('funding_source_id')->nullable();
            $table->uuid('organization_unit_id')->nullable();
            $table->jsonb('context')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'decision']);
            $table->index(['permission', 'decision']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authorization_logs');
    }
};

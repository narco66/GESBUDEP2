<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 4 « Engagement » — Réservation budgétaire enrichie.
 *
 * Migration ADDITIVE et RÉVERSIBLE : durée de validité et date d'expiration de la réservation
 * (règle métier : une réservation expirée ne peut plus être consommée par un visa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_reservations', function (Blueprint $table) {
            $table->unsignedInteger('validity_days')->default(90)->after('status');
            $table->date('expires_at')->nullable()->after('validity_days');
        });
    }

    public function down(): void
    {
        Schema::table('credit_reservations', function (Blueprint $table) {
            $table->dropColumn(['validity_days', 'expires_at']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rôles/habilitations CEEAC — Lot 3. Périmètres d'autorisation additionnels (§26) :
 *  - `role_scopes` : périmètre par défaut d'un rôle (ex. filière Budget limitée à certaines sources).
 *  - `assignment_scopes` : périmètre spécifique d'une affectation (ex. un comptable limité à un centre
 *    de coût, un exercice, un projet).
 * Le périmètre ORGANISATIONNEL descendant est calculé par OrganizationScopeService (hiérarchie parent→
 * enfants) ; ces tables portent les périmètres NON hiérarchiques. Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_scopes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('role_id');
            $table->string('scope_type', 40);   // ScopeType
            $table->string('scope_value');       // valeur (code source, id exercice, code projet…)
            $table->timestamps();

            $table->index(['role_id', 'scope_type']);
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
        });

        Schema::create('assignment_scopes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_assignment_id');
            $table->string('scope_type', 40);
            $table->string('scope_value');
            $table->timestamps();

            $table->index(['user_assignment_id', 'scope_type']);
            $table->foreign('user_assignment_id')->references('id')->on('user_assignments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_scopes');
        Schema::dropIfExists('role_scopes');
    }
};

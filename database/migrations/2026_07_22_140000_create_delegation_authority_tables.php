<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rôles/habilitations CEEAC — Lot 5. Rend la délégation GÉNÉRIQUE réellement applicable et ajoute les
 * prises de fonction temporaires :
 *  - `delegation_permissions` : sous-ensemble de permissions effectivement déléguées par un acte de
 *    délégation (si vide, l'acte délègue toutes les permissions du rôle porté).
 *  - `acting_assignments` : intérims et suppléances datés (une personne agit pour un titulaire pendant une
 *    période), sans jamais altérer l'affectation du titulaire ni l'historique.
 * Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delegation_permissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('delegation_id');
            $table->string('permission_name');
            $table->timestamps();

            $table->unique(['delegation_id', 'permission_name']);
            $table->foreign('delegation_id')->references('id')->on('delegations')->cascadeOnDelete();
        });

        Schema::create('acting_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('acting_user_id');            // la personne qui assure l'intérim/la suppléance
            $table->uuid('titular_user_id')->nullable(); // le titulaire remplacé (si connu)
            $table->uuid('position_id')->nullable();
            $table->uuid('organization_unit_id')->nullable();
            $table->string('role_name')->nullable();   // rôle conféré pendant la période
            $table->string('type', 20);                // ActingType (interim|suppleance)
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('reason')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->index(['acting_user_id', 'status']);
            $table->index(['type', 'status']);
            $table->foreign('acting_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('titular_user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acting_assignments');
        Schema::dropIfExists('delegation_permissions');
    }
};

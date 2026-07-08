<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rôles/habilitations CEEAC — Lot 1 (fondations). Cadrage : SUPERPOSER les 16 rôles institutionnels au
 * modèle fonctionnel existant. `role_profiles` porte les MÉTADONNÉES institutionnelles d'un rôle Spatie
 * (catégorie fonctionnelle, grade hiérarchique, filière, rattachement organisationnel type, description,
 * rôles fonctionnels d'origine mappés) SANS altérer les tables Spatie ni les 12 rôles fonctionnels
 * existants. Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('role_id');          // FK vers roles (Spatie, bigint)
            $table->string('code', 60)->unique();           // slug institutionnel (expert, directeur-budget…)
            $table->string('category', 30);                 // RoleCategory
            $table->unsignedSmallInteger('grade_level')->default(0); // grade hiérarchique (0 = non gradé)
            $table->boolean('is_institutional')->default(true);      // rôle CEEAC (vs rôle fonctionnel legacy)
            $table->string('org_unit_type', 30)->nullable(); // rattachement type (service/direction/departement…)
            $table->string('default_org_code', 30)->nullable(); // structure de rattachement par défaut (ex. DSG-DPPB-SB)
            $table->text('description')->nullable();
            $table->json('mapped_from')->nullable();         // rôles fonctionnels d'origine (migration)
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('category');
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_profiles');
    }
};

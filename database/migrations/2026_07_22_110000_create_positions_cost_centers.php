<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rôles/habilitations CEEAC — Lot 2. Sépare/enrichit les POSTES et introduit les CENTRES DE COÛT comme
 * entités (§16-17 du référentiel) :
 *  - `position_types` : catalogue des types de poste (grade).
 *  - `cost_centers` : centres de coût rattachés à une structure (auparavant simple chaîne sur les unités).
 *  - enrichit `positions` : type de poste, type d'unité de rattachement, rôle applicatif par défaut.
 * Le lien personne↔poste reste porté par `user_assignments.position_id` (cadrage : user = personne).
 * Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('position_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->string('label');
            $table->string('category', 30)->nullable();     // RoleCategory
            $table->unsignedSmallInteger('hierarchy_level')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('cost_centers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->string('label');
            $table->uuid('organization_unit_id')->nullable();
            $table->uuid('funding_source_id')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index('organization_unit_id');
            $table->foreign('organization_unit_id')->references('id')->on('organization_units')->nullOnDelete();
            $table->foreign('funding_source_id')->references('id')->on('funding_sources')->nullOnDelete();
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->uuid('position_type_id')->nullable()->after('category');
            $table->string('org_unit_type', 30)->nullable()->after('level');  // service/direction/departement…
            $table->string('default_role_code', 60)->nullable()->after('org_unit_type'); // rôle CEEAC applicatif par défaut

            $table->foreign('position_type_id')->references('id')->on('position_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->dropForeign(['position_type_id']);
            $table->dropColumn(['position_type_id', 'org_unit_type', 'default_role_code']);
        });
        Schema::dropIfExists('cost_centers');
        Schema::dropIfExists('position_types');
    }
};

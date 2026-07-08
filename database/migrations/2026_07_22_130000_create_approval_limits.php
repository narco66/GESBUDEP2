<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rôles/habilitations CEEAC — Lot 4. Référentiel des PLAFONDS D'AUTORISATION (§28) : un plafond borne le
 * montant qu'un sujet (rôle / poste / personne / structure) peut autoriser pour une opération donnée
 * (engagement, liquidation, ordonnancement, paiement, marché…), éventuellement restreint à une source de
 * financement, une devise, une période et rattaché à un ACTE. Le champ `escalation_subject_*` désigne
 * l'autorité vers laquelle escalader en cas de dépassement. Migration additive et réversible ; aucune
 * règle n'est codée en dur (tout est configuré en base).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_limits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('subject_kind', 30);          // LimitSubjectKind (role|position|user|organization_unit)
            $table->string('subject_ref');               // nom de rôle / code poste / id user / code structure
            $table->string('operation', 30);             // ApprovalOperation
            $table->uuid('funding_source_id')->nullable(); // null = toutes sources
            $table->string('currency', 8)->default('XAF');
            $table->decimal('min_amount', 18, 4)->default(0);   // borne basse de la bande de compétence
            $table->decimal('max_amount', 18, 4)->nullable();   // null = plafond illimité
            $table->date('period_start')->nullable();    // validité du plafond (datée, non rétroactive)
            $table->date('period_end')->nullable();
            $table->string('act_reference')->nullable(); // acte conférant le plafond (décision/arrêté)
            $table->string('escalation_subject_kind', 30)->nullable(); // autorité d'escalade
            $table->string('escalation_subject_ref')->nullable();
            $table->unsignedSmallInteger('priority')->default(0); // départage (plus spécifique = plus haut)
            $table->boolean('is_active')->default(true);
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index(['operation', 'subject_kind']);
            $table->index(['subject_kind', 'subject_ref']);
            $table->foreign('funding_source_id')->references('id')->on('funding_sources')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_limits');
    }
};

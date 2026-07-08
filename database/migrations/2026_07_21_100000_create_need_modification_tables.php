<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modification des Expressions de besoins — Lot 1 (fondations). Cadrage : snapshots dédiés + journal
 * unifié.
 *  - Enrichit `needs` : lien de complément (parent_need_id), champs déverrouillés pour correction
 *    ciblée (unlocked_fields), montant validé de référence (original_amount, base du « réductible »),
 *    compteurs de version. La colonne `version` existante sert de VERROU OPTIMISTE.
 *  - `need_versions` + `need_version_lines` : SNAPSHOT IMMUABLE (en-tête + lignes) d'une version validée,
 *    numéroté V1/V2/V3 — la version validée n'est jamais écrasée.
 *  - `need_modifications` : JOURNAL UNIFIÉ typé (retour ciblé/révision/complément/réduction/réouverture/
 *    annulation) portant motif, champs déverrouillés, analyse d'impact figée, validations à reprendre,
 *    autorisation. Migration ADDITIVE et RÉVERSIBLE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('needs', function (Blueprint $table) {
            $table->uuid('parent_need_id')->nullable()->after('id');            // expression complémentaire → besoin initial
            $table->json('unlocked_fields')->nullable()->after('current_step'); // correction ciblée : champs éditables
            $table->decimal('original_amount', 18, 4)->nullable()->after('estimated_amount'); // montant validé de référence
            $table->unsignedInteger('revision_number')->default(0)->after('version');
            $table->unsignedInteger('current_version_no')->default(0)->after('revision_number');

            $table->foreign('parent_need_id')->references('id')->on('needs')->nullOnDelete();
        });

        Schema::create('need_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('need_id');
            $table->unsignedInteger('version_no');
            $table->string('version_label');                 // EB-...-V1
            $table->string('snapshot_status', 30);           // statut au moment du snapshot
            // Snapshot d'en-tête (valeurs figées, pas de FK pour préserver l'historique).
            $table->string('subject')->nullable();
            $table->string('need_type', 30)->nullable();
            $table->string('priority', 20)->nullable();
            $table->uuid('organization_unit_id')->nullable();
            $table->string('beneficiary')->nullable();
            $table->uuid('budget_line_id')->nullable();
            $table->uuid('pap_item_id')->nullable();
            $table->uuid('currency_id')->nullable();
            $table->decimal('estimated_amount', 18, 4)->default(0);
            $table->text('justification')->nullable();
            $table->text('observations')->nullable();
            $table->string('pap_status', 20)->nullable();
            $table->date('desired_date')->nullable();
            // Métadonnées de version.
            $table->text('reason')->nullable();
            $table->string('change_type', 20)->nullable();   // administrative|financial|pap|organizational
            $table->decimal('financial_impact', 18, 4)->nullable();
            $table->string('sha256', 64)->nullable();
            $table->uuid('document_id')->nullable();          // fiche PDF archivée (Lot 8)
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['need_id', 'version_no']);
            $table->index('need_id');
            $table->foreign('need_id')->references('id')->on('needs')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('need_version_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('need_version_id');
            $table->string('description')->nullable();
            $table->string('item_type', 30)->nullable();
            $table->string('unit_of_measure', 30)->nullable();
            $table->decimal('quantity', 18, 4)->default(0);
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('amount', 18, 4)->default(0);
            $table->uuid('budget_line_id')->nullable();
            $table->text('specifications')->nullable();
            $table->timestamps();

            $table->index('need_version_id');
            $table->foreign('need_version_id')->references('id')->on('need_versions')->cascadeOnDelete();
        });

        Schema::create('need_modifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('need_id');
            $table->uuid('need_version_id')->nullable();      // version résultante (révision)
            $table->string('type', 30);                       // NeedModificationType
            $table->string('status', 20)->default('requested'); // NeedModificationStatus
            $table->string('change_type', 20)->nullable();    // administrative|financial|pap|organizational
            $table->text('reason')->nullable();
            $table->json('unlocked_fields')->nullable();      // retour ciblé
            $table->json('impact')->nullable();               // analyse d'impact FIGÉE
            $table->json('validations_to_reset')->nullable(); // niveaux de validation à reprendre
            $table->decimal('amount_before', 18, 4)->nullable();
            $table->decimal('amount_after', 18, 4)->nullable();
            $table->date('correction_due_date')->nullable();
            $table->string('correction_priority', 20)->nullable();
            $table->uuid('organization_unit_id')->nullable(); // périmètre (anti-IDOR)
            $table->uuid('requested_by')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->uuid('authorized_by')->nullable();
            $table->string('authorization_reference')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['need_id', 'type']);
            $table->index('status');
            $table->foreign('need_id')->references('id')->on('needs')->cascadeOnDelete();
            $table->foreign('need_version_id')->references('id')->on('need_versions')->nullOnDelete();
            $table->foreign('organization_unit_id')->references('id')->on('organization_units')->nullOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('authorized_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('need_modifications');
        Schema::dropIfExists('need_version_lines');
        Schema::dropIfExists('need_versions');

        Schema::table('needs', function (Blueprint $table) {
            $table->dropForeign(['parent_need_id']);
            $table->dropColumn(['parent_need_id', 'unlocked_fields', 'original_amount', 'revision_number', 'current_version_no']);
        });
    }
};

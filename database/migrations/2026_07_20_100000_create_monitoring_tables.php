<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Suivi, Rapprochement & Reporting » — Lot 1 (fondations). Crée la couche de PERSISTANCE
 * CIBLÉE (cadrage : on ne persiste QUE ce qui a un cycle de vie, pas les rapprochements recalculables) :
 *  - anomalies + anomaly_actions       : registre transversal des anomalies (§24) et leur journal.
 *  - reconciliation_differences        : écarts de rapprochement détectés (§23) — le rapprochement lui-
 *                                        même est calculé depuis les sources, seul l'écart est stocké.
 *  - alerts                            : alertes persistées, classées/escaladées (§25).
 *  - corrective_action_plans + actions : plans d'action correctifs et leurs actions (§26).
 * Toutes les tables portent un `organization_unit_id` nullable pour le périmètre (anti-IDOR) et des
 * champs d'entité polymorphes (entity_type/entity_id) pour le drill-up vers le dossier source.
 * Migration ADDITIVE et RÉVERSIBLE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anomalies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->unique();           // ANO-YYYY-NNNN
            $table->uuid('exercise_id')->nullable();
            $table->string('category', 30);                  // AnomalyType
            $table->string('severity', 20)->default('medium'); // AnomalySeverity
            $table->string('status', 20)->default('detected'); // AnomalyStatus
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('source', 40)->default('manual'); // 'manual' | 'auto' | code de contrôle
            $table->string('entity_type', 60)->nullable();   // dossier source (drill-up)
            $table->uuid('entity_id')->nullable();
            $table->uuid('organization_unit_id')->nullable();
            $table->decimal('amount', 18, 2)->nullable();    // pour les anomalies financières
            $table->uuid('detected_by')->nullable();
            $table->timestamp('detected_at')->nullable();
            $table->uuid('assigned_to')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->uuid('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'severity']);
            $table->index(['category', 'status']);
            $table->index(['entity_type', 'entity_id']);
            $table->index(['exercise_id', 'organization_unit_id']);
            $table->foreign('exercise_id')->references('id')->on('exercises')->nullOnDelete();
            $table->foreign('organization_unit_id')->references('id')->on('organization_units')->nullOnDelete();
            $table->foreign('detected_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('assigned_to')->references('id')->on('users')->nullOnDelete();
            $table->foreign('closed_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('anomaly_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('anomaly_id');
            $table->string('action', 30);                    // qualify|assign|analyze|correct|validate|close|reopen|comment
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('comment')->nullable();
            $table->uuid('performed_by')->nullable();
            $table->timestamp('performed_at')->nullable();
            $table->timestamps();

            $table->index(['anomaly_id', 'performed_at']);
            $table->foreign('anomaly_id')->references('id')->on('anomalies')->cascadeOnDelete();
            $table->foreign('performed_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('reconciliation_differences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->unique();           // ECR-YYYY-NNNN
            $table->uuid('exercise_id')->nullable();
            $table->string('reconciliation_type', 40);       // ReconciliationType
            $table->string('difference_kind', 40);           // amount_gap|missing_downstream|over_amount|beneficiary_mismatch|duplicate|…
            $table->string('left_type', 60)->nullable();     // source A
            $table->uuid('left_id')->nullable();
            $table->string('right_type', 60)->nullable();    // source B (null si absente, ex. besoin non engagé)
            $table->uuid('right_id')->nullable();
            $table->decimal('expected_amount', 18, 2)->nullable();
            $table->decimal('observed_amount', 18, 2)->nullable();
            $table->decimal('difference_amount', 18, 2)->nullable();
            $table->string('severity', 20)->default('medium'); // AnomalySeverity
            $table->string('status', 20)->default('detected'); // DifferenceStatus
            $table->text('description')->nullable();
            $table->text('cause')->nullable();
            $table->uuid('organization_unit_id')->nullable();
            $table->uuid('responsible_id')->nullable();
            $table->date('due_date')->nullable();
            $table->uuid('detected_by')->nullable();
            $table->timestamp('detected_at')->nullable();
            $table->uuid('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->uuid('anomaly_id')->nullable();          // écart escaladé en anomalie
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['reconciliation_type', 'status']);
            $table->index(['status', 'severity']);
            $table->index(['left_type', 'left_id']);
            $table->index(['exercise_id', 'organization_unit_id']);
            $table->foreign('exercise_id')->references('id')->on('exercises')->nullOnDelete();
            $table->foreign('organization_unit_id')->references('id')->on('organization_units')->nullOnDelete();
            $table->foreign('responsible_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('detected_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('resolved_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('anomaly_id')->references('id')->on('anomalies')->nullOnDelete();
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->unique();           // ALT-YYYY-NNNN
            $table->uuid('exercise_id')->nullable();
            $table->string('type', 50);                      // code d'alerte (budget_overrun, blocked_case, …)
            $table->string('level', 20)->default('medium');  // AlertLevel
            $table->string('title');
            $table->text('message')->nullable();
            $table->string('entity_type', 60)->nullable();
            $table->uuid('entity_id')->nullable();
            $table->uuid('organization_unit_id')->nullable();
            $table->string('status', 20)->default('open');   // open|acknowledged|resolved|escalated|closed
            $table->date('due_date')->nullable();
            $table->uuid('acknowledged_by')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->uuid('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('raised_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'level']);
            $table->index(['type', 'status']);
            $table->index(['entity_type', 'entity_id']);
            $table->index(['exercise_id', 'organization_unit_id']);
            $table->foreign('exercise_id')->references('id')->on('exercises')->nullOnDelete();
            $table->foreign('organization_unit_id')->references('id')->on('organization_units')->nullOnDelete();
            $table->foreign('acknowledged_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('resolved_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('corrective_action_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->unique();           // PAC-YYYY-NNNN
            $table->uuid('exercise_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('origin', 20)->default('manual'); // anomaly|difference|alert|audit|report|indicator|manual
            $table->string('source_type', 60)->nullable();   // entité d'origine (anomalie, écart…)
            $table->uuid('source_id')->nullable();
            $table->string('priority', 20)->default('medium');
            $table->string('status', 20)->default('to_plan'); // ActionPlanStatus
            $table->uuid('responsible_id')->nullable();
            $table->date('due_date')->nullable();
            $table->unsignedTinyInteger('progress')->default(0); // 0..100
            $table->uuid('organization_unit_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('validated_by')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->text('closure_comment')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index(['origin', 'status']);
            $table->index(['source_type', 'source_id']);
            $table->index(['exercise_id', 'organization_unit_id']);
            $table->foreign('exercise_id')->references('id')->on('exercises')->nullOnDelete();
            $table->foreign('organization_unit_id')->references('id')->on('organization_units')->nullOnDelete();
            $table->foreign('responsible_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('validated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('corrective_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('plan_id');
            $table->string('title');
            $table->text('description')->nullable();
            $table->uuid('responsible_id')->nullable();
            $table->date('due_date')->nullable();
            $table->string('priority', 20)->default('medium');
            $table->string('status', 20)->default('to_plan'); // ActionPlanStatus
            $table->unsignedTinyInteger('progress')->default(0);
            $table->text('proof')->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['plan_id', 'status']);
            $table->foreign('plan_id')->references('id')->on('corrective_action_plans')->cascadeOnDelete();
            $table->foreign('responsible_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('corrective_actions');
        Schema::dropIfExists('corrective_action_plans');
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('reconciliation_differences');
        Schema::dropIfExists('anomaly_actions');
        Schema::dropIfExists('anomalies');
    }
};

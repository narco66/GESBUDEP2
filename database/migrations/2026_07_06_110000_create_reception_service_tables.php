<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 3 « Liquidation » — Réception (quantitative/qualitative + PV) & service fait (constatation +
 * certification). Tables DÉDIÉES (décision de cadrage DSI). Migration additive/réversible : nouvelles
 * tables uniquement, aucune donnée existante touchée. Rattachées à l'engagement (et éventuellement à
 * une liquidation), avec lignes de réception rapprochées des lignes d'engagement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignUuid('commitment_id')->constrained('commitments')->restrictOnDelete();
            $table->uuid('liquidation_id')->nullable();
            $table->string('reference', 60)->unique();
            $table->string('reception_type', 20)->default('provisional'); // provisional | final | partial
            $table->date('reception_date');
            $table->string('location')->nullable();
            $table->text('commission_members')->nullable();
            $table->string('conformity', 20)->default('total'); // total | partial | non_conforme | reserves
            $table->boolean('has_reserves')->default(false);
            $table->text('reserves')->nullable();
            $table->date('reserves_lifted_at')->nullable();
            $table->string('pv_status', 20)->default('draft'); // draft | provisional | final | reserves | rejected
            $table->text('observations')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['commitment_id', 'status']);
            $table->foreign('liquidation_id')->references('id')->on('liquidations')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->uuid('commitment_line_id')->nullable();
            $table->string('description')->nullable();
            $table->decimal('ordered_qty', 20, 4)->default(0);
            $table->decimal('received_qty', 20, 4)->default(0);
            $table->decimal('accepted_qty', 20, 4)->default(0);
            $table->decimal('rejected_qty', 20, 4)->default(0);
            $table->decimal('unit_price', 20, 4)->default(0);
            $table->string('conformity', 20)->default('total');
            $table->timestamps();

            $table->foreign('commitment_line_id')->references('id')->on('commitment_lines')->nullOnDelete();
        });

        Schema::create('service_certifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignUuid('commitment_id')->constrained('commitments')->restrictOnDelete();
            $table->uuid('liquidation_id')->nullable();
            $table->string('reference', 60)->unique();
            $table->string('nature')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->text('deliverables')->nullable();
            $table->decimal('execution_level', 6, 2)->default(100); // % d'exécution
            $table->decimal('concerned_amount', 20, 4)->default(0);
            $table->string('conformity', 20)->default('total');
            $table->boolean('has_blocking_reserve')->default(false);
            $table->text('reserves')->nullable();
            $table->uuid('constated_by')->nullable();
            $table->timestamp('constated_at')->nullable();
            $table->uuid('certified_by')->nullable();
            $table->timestamp('certified_at')->nullable();
            $table->string('status', 30)->default('constated'); // constated | certified | rejected
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['commitment_id', 'status']);
            $table->foreign('liquidation_id')->references('id')->on('liquidations')->nullOnDelete();
            $table->foreign('constated_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('certified_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_lines');
        Schema::dropIfExists('service_certifications');
        Schema::dropIfExists('goods_receipts');
    }
};

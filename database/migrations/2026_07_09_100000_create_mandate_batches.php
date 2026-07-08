<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 6 « Ordonnancement » — BORDEREAU DE MANDATS (table dédiée + lignes), décision de cadrage DSI.
 *
 * L'ordonnateur regroupe les ordonnancements émis (mandats signés) dans un bordereau de transmission,
 * qui est transmis à l'Agent comptable pour prise en charge. Chaque ligne rattache un ordonnancement
 * et porte la décision comptable ligne à ligne (pris en charge / rejeté). Migration additive/réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mandate_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('exercise_id');
            $table->uuid('organization_unit_id')->nullable();     // périmètre (anti-IDOR), via l'ordonnateur
            $table->string('reference', 40)->unique();            // BOR-2026-0001
            $table->date('batch_date');
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->unsignedInteger('items_count')->default(0);
            // draft | transmitted | acknowledged | taken_charge | partially_taken_charge | returned | closed
            $table->string('status', 30)->default('draft');
            $table->uuid('created_by')->nullable();               // ordonnateur qui prépare
            $table->uuid('transmitted_by')->nullable();
            $table->timestamp('transmitted_at')->nullable();
            $table->uuid('acknowledged_by')->nullable();          // comptable qui accuse réception
            $table->timestamp('acknowledged_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['exercise_id', 'status']);
            $table->foreign('exercise_id')->references('id')->on('exercises')->cascadeOnDelete();
            $table->foreign('organization_unit_id')->references('id')->on('organization_units')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('transmitted_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('acknowledged_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('mandate_batch_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('mandate_batch_id');
            $table->uuid('payment_order_id');
            $table->uuid('payment_mandate_id')->nullable();
            $table->decimal('amount', 18, 4)->default(0);
            $table->string('status', 20)->default('pending');     // pending | taken_charge | rejected | returned
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['mandate_batch_id', 'payment_order_id']);
            $table->foreign('mandate_batch_id')->references('id')->on('mandate_batches')->cascadeOnDelete();
            $table->foreign('payment_order_id')->references('id')->on('payment_orders')->cascadeOnDelete();
            $table->foreign('payment_mandate_id')->references('id')->on('payment_mandates')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mandate_batch_items');
        Schema::dropIfExists('mandate_batches');
    }
};

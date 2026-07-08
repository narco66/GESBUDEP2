<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 6 « Tiers » — Risques & blocages (tables dédiées). `third_party_risks` : évaluations datées du
 * niveau de risque (faible → critique) avec motif, mitigation et date de révision. `third_party_blocks` :
 * blocages temporaires/définitifs motivés, décidés par une autorité, avec période et levée. Migration
 * additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('third_party_risks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('third_party_id');
            $table->string('level', 20);            // low | medium | high | critical
            $table->string('reason');
            $table->text('mitigation')->nullable();
            $table->date('review_date')->nullable();
            $table->uuid('evaluated_by')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->boolean('is_current')->default(true);
            $table->timestamps();

            $table->index(['third_party_id', 'is_current']);
            $table->foreign('third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
            $table->foreign('evaluated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('third_party_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('third_party_id');
            $table->string('block_type', 20)->default('temporary'); // temporary | permanent
            $table->string('reason');
            $table->string('authority')->nullable();  // autorité ayant décidé le blocage
            $table->date('start_date');
            $table->date('end_date')->nullable();      // null = sans terme (définitif)
            $table->string('status', 20)->default('active'); // active | lifted
            $table->uuid('lifted_by')->nullable();
            $table->timestamp('lifted_at')->nullable();
            $table->string('lift_reason')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->index(['third_party_id', 'status']);
            $table->foreign('third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
            $table->foreign('lifted_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_blocks');
        Schema::dropIfExists('third_party_risks');
    }
};

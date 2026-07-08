<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 5 « Liquidation » — Référentiel de taux (taxes & retenues) configurable, daté et versionné.
 * La spec interdit les taux codés en dur : chaque taux (TVA, retenue de garantie/fiscale/sociale…)
 * est résolu depuis ce référentiel selon son code et sa période de validité. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('withholding_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 30);                 // TVA | RG | RF | RS | PEN …
            $table->string('label');
            $table->string('kind', 20)->default('withholding'); // tax | withholding | penalty
            $table->decimal('rate', 8, 4)->default(0);  // en pourcentage
            $table->string('account_code', 30)->nullable(); // compte d'imputation
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->index(['code', 'effective_from']);
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('withholding_rates');
    }
};

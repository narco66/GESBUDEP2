<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 4 « Liquidation » — Facture fournisseur & anti-doublon. Tables dédiées (décision DSI). Migration
 * additive/réversible : nouvelles tables + colonne de lien sur liquidations. Unicité de la facture
 * par (fournisseur, numéro, exercice) via un index UNIQUE PARTIEL (PostgreSQL) ignorant les lignes
 * archivées (soft-deletes), de sorte qu'une facture annulée/déjà liquidée ne puisse être réutilisée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignUuid('third_party_id')->constrained('third_parties')->restrictOnDelete();
            $table->uuid('commitment_id')->nullable();
            $table->string('reference', 100); // numéro de facture du fournisseur
            $table->string('invoice_type', 20)->default('invoice'); // invoice | credit_note | proforma | rectificative
            $table->date('issue_date')->nullable();
            $table->date('reception_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('amount_ht', 20, 4)->default(0);
            $table->decimal('taxes_amount', 20, 4)->default(0);
            $table->decimal('amount_ttc', 20, 4)->default(0);
            $table->foreignUuid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('exchange_rate', 20, 10)->default(1);
            $table->string('contract_reference', 100)->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('mail_registration_no', 60)->nullable();
            $table->boolean('has_document')->default(false);
            $table->string('status', 20)->default('registered'); // registered | liquidated | rejected | cancelled
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['exercise_id', 'status']);
            $table->index(['third_party_id', 'reference']);
            $table->foreign('commitment_id')->references('id')->on('commitments')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        // Unicité anti-doublon (fournisseur, numéro, exercice) sur les factures non archivées.
        DB::statement('CREATE UNIQUE INDEX supplier_invoices_unique_active
            ON supplier_invoices (third_party_id, reference, exercise_id)
            WHERE deleted_at IS NULL');

        Schema::create('supplier_invoice_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('supplier_invoice_id')->constrained('supplier_invoices')->cascadeOnDelete();
            $table->string('description')->nullable();
            $table->decimal('quantity', 20, 4)->default(0);
            $table->decimal('unit_price', 20, 4)->default(0);
            $table->decimal('amount', 20, 4)->default(0);
            $table->decimal('taxes_amount', 20, 4)->default(0);
            $table->timestamps();
        });

        Schema::table('liquidations', function (Blueprint $table) {
            $table->uuid('supplier_invoice_id')->nullable()->after('need_id');
            $table->foreign('supplier_invoice_id')->references('id')->on('supplier_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('liquidations', function (Blueprint $table) {
            $table->dropForeign(['supplier_invoice_id']);
            $table->dropColumn('supplier_invoice_id');
        });

        Schema::dropIfExists('supplier_invoice_lines');
        DB::statement('DROP INDEX IF EXISTS supplier_invoices_unique_active');
        Schema::dropIfExists('supplier_invoices');
    }
};

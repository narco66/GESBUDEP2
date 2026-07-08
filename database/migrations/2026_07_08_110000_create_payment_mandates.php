<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 5 « Ordonnancement » — MANDAT DE PAIEMENT, table dédiée (décision de cadrage DSI : tables
 * dédiées complètes plutôt qu'extension de payment_orders).
 *
 * Le mandat est l'acte signé par l'ordonnateur qui donne l'ordre de payer. Il est rattaché à un
 * ordonnancement, porte le n° de mandat, le bénéficiaire, le montant net à payer, le signataire et
 * l'empreinte de signature (immuabilité), et référence la délégation qui couvre la signature. Une
 * rectification/réémission de l'ordonnancement produit une nouvelle version de mandat (versionnage).
 * Migration additive et réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_mandates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payment_order_id');
            $table->uuid('delegation_id')->nullable();           // délégation couvrant la signature
            $table->string('reference', 40)->unique();           // n° de mandat MND-2026-0001
            $table->date('mandate_date');
            $table->decimal('amount', 18, 4)->default(0);        // net à payer
            $table->uuid('currency_id')->nullable();
            $table->string('beneficiary_name')->nullable();
            $table->string('beneficiary_account')->nullable();
            $table->uuid('signatory_id')->nullable();            // ordonnateur/suppléant signataire
            $table->timestamp('signed_at')->nullable();
            $table->string('signature_hash', 128)->nullable();   // empreinte d'immuabilité
            $table->string('status', 20)->default('draft');      // draft | signed | cancelled | superseded
            $table->unsignedInteger('version')->default(1);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['payment_order_id', 'version']);
            $table->foreign('payment_order_id')->references('id')->on('payment_orders')->cascadeOnDelete();
            $table->foreign('delegation_id')->references('id')->on('ordonnateur_delegations')->nullOnDelete();
            $table->foreign('currency_id')->references('id')->on('currencies')->nullOnDelete();
            $table->foreign('signatory_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_mandates');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('third_parties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 30);
            $table->string('code', 30)->unique();
            $table->string('legal_name', 255);
            $table->string('tax_id', 60)->nullable();
            $table->string('registration_no', 60)->nullable();
            $table->string('country_code', 3)->nullable();
            $table->string('status', 30)->default('active');
            $table->string('risk_level', 30)->default('normal');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'type']);
        });

        Schema::create('third_party_bank_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('third_party_id')->constrained('third_parties')->restrictOnDelete();
            $table->string('bank_name', 120)->nullable();
            $table->string('iban_or_account', 60);
            $table->foreignUuid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->string('status', 30)->default('pending');
            $table->timestampTz('verified_at')->nullable();
            $table->uuid('verified_by')->nullable();
            $table->timestamps();

            $table->unique(['third_party_id', 'iban_or_account', 'currency_id']);
        });

        Schema::create('needs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignUuid('organization_unit_id')->constrained('organization_units')->restrictOnDelete();
            $table->foreignUuid('requester_id')->constrained('users')->restrictOnDelete();
            $table->uuid('pap_item_id')->nullable();
            $table->uuid('budget_line_id')->nullable();
            $table->string('reference', 60)->unique();
            $table->string('need_type', 30)->default('goods');
            $table->string('subject', 500);
            $table->text('justification')->nullable();
            $table->string('priority', 30)->default('medium');
            $table->decimal('estimated_amount', 20, 4)->default(0);
            $table->foreignUuid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('pap_status', 30)->default('aligned');
            $table->string('budget_status', 30)->default('provisioned');
            $table->string('status', 30)->default('draft');
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['exercise_id', 'organization_unit_id', 'status']);
        });

        Schema::create('need_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('need_id')->constrained('needs')->restrictOnDelete();
            $table->string('item_type', 30);
            $table->string('description', 500);
            $table->decimal('quantity', 20, 4)->default(1);
            $table->decimal('unit_price', 20, 4)->default(0);
            $table->decimal('estimated_amount', 20, 4)->default(0);
            $table->date('requested_date')->nullable();
            $table->text('specifications')->nullable();
            $table->timestamps();
        });

        Schema::create('commitments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->uuid('need_id')->nullable();
            $table->foreignUuid('third_party_id')->constrained('third_parties')->restrictOnDelete();
            $table->uuid('contract_id')->nullable();
            $table->string('reference', 60)->unique();
            $table->string('commitment_type', 30)->default('administrative');
            $table->date('commitment_date');
            $table->decimal('total_amount', 20, 4)->default(0);
            $table->foreignUuid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('status', 30)->default('draft');
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['exercise_id', 'third_party_id', 'status']);
        });

        Schema::table('commitments', function (Blueprint $table) {
            $table->foreign('need_id')->references('id')->on('needs')->nullOnDelete();
        });

        Schema::create('commitment_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('commitment_id')->constrained('commitments')->restrictOnDelete();
            $table->uuid('need_line_id')->nullable();
            $table->foreignUuid('budget_line_id')->constrained('budget_lines')->restrictOnDelete();
            $table->string('description', 500)->nullable();
            $table->decimal('amount', 20, 4);
            $table->string('status', 30)->default('active');
            $table->timestamps();
        });

        Schema::create('credit_reservations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('commitment_line_id')->constrained('commitment_lines')->restrictOnDelete();
            $table->foreignUuid('budget_line_id')->constrained('budget_lines')->restrictOnDelete();
            $table->date('reservation_date');
            $table->decimal('amount', 20, 4);
            $table->decimal('released_amount', 20, 4)->default(0);
            $table->string('status', 30)->default('active');
            $table->timestampTz('closed_at')->nullable();
            $table->uuid('created_by');
            $table->timestamps();

            $table->index(['budget_line_id', 'status']);
        });

        Schema::create('liquidations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignUuid('commitment_id')->constrained('commitments')->restrictOnDelete();
            $table->uuid('receipt_id')->nullable();
            $table->string('reference', 60)->unique();
            $table->string('invoice_reference', 60)->nullable();
            $table->date('invoice_date')->nullable();
            $table->decimal('gross_amount', 20, 4)->default(0);
            $table->decimal('taxes_amount', 20, 4)->default(0);
            $table->decimal('deductions_amount', 20, 4)->default(0);
            $table->decimal('penalties_amount', 20, 4)->default(0);
            $table->decimal('advances_amount', 20, 4)->default(0);
            $table->decimal('net_amount', 20, 4)->default(0);
            $table->foreignUuid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('status', 30)->default('draft');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['commitment_id', 'status']);
        });

        Schema::create('payment_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignUuid('liquidation_id')->constrained('liquidations')->restrictOnDelete();
            $table->string('reference', 60)->unique();
            $table->date('order_date');
            $table->decimal('ordered_amount', 20, 4);
            $table->foreignUuid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('status', 30)->default('draft');
            $table->uuid('issued_by')->nullable();
            $table->timestampTz('transmitted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['liquidation_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignUuid('payment_order_id')->constrained('payment_orders')->restrictOnDelete();
            $table->uuid('batch_id')->nullable();
            $table->uuid('third_party_bank_account_id')->nullable();
            $table->string('reference', 60)->unique();
            $table->string('payment_method', 30)->default('transfer');
            $table->date('payment_date');
            $table->date('value_date')->nullable();
            $table->decimal('amount', 20, 4);
            $table->foreignUuid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('bank_reference', 60)->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['payment_order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_orders');
        Schema::dropIfExists('liquidations');
        Schema::dropIfExists('credit_reservations');
        Schema::dropIfExists('commitment_lines');
        Schema::dropIfExists('commitments');
        Schema::dropIfExists('need_lines');
        Schema::dropIfExists('needs');
        Schema::dropIfExists('third_party_bank_accounts');
        Schema::dropIfExists('third_parties');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_models', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 60);
            $table->unsignedInteger('version_no');
            $table->string('module', 60);
            $table->string('operation_type', 60);
            $table->string('status', 30)->default('draft');
            $table->date('effective_from')->nullable();
            $table->timestamps();

            $table->unique(['code', 'version_no']);
        });

        Schema::create('workflow_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('model_id')->constrained('workflow_models')->restrictOnDelete();
            $table->string('code', 60);
            $table->string('label', 120);
            $table->unsignedSmallInteger('step_order');
            $table->string('step_type', 30)->default('sequential');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->jsonb('condition_json')->nullable();
            $table->unsignedInteger('sla_hours')->nullable();
            $table->timestamps();

            $table->unique(['model_id', 'code']);
        });

        Schema::create('workflow_instances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('model_id')->constrained('workflow_models')->restrictOnDelete();
            $table->foreignUuid('exercise_id')->nullable()->constrained('exercises')->nullOnDelete();
            $table->string('entity_type', 60);
            $table->uuid('entity_id');
            $table->uuid('current_step_id')->nullable();
            $table->string('status', 30)->default('in_progress');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestamps();

            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('workflow_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('instance_id')->constrained('workflow_instances')->restrictOnDelete();
            $table->foreignUuid('step_id')->constrained('workflow_steps')->restrictOnDelete();
            $table->string('action', 30);
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->uuid('delegated_from_id')->nullable();
            $table->text('comment')->nullable();
            $table->timestampTz('acted_at');
            $table->string('content_hash', 64)->nullable();
            $table->timestamps();

            $table->index(['instance_id', 'acted_at']);
        });

        Schema::create('document_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 60)->unique();
            $table->string('label', 120);
            $table->string('module', 60)->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->nullable()->constrained('exercises')->nullOnDelete();
            $table->foreignUuid('document_type_id')->nullable()->constrained('document_types')->nullOnDelete();
            $table->string('title', 255);
            $table->string('classification', 30)->default('internal');
            $table->unsignedInteger('current_version_no')->default(1);
            $table->date('retention_until')->nullable();
            $table->boolean('legal_hold')->default(false);
            $table->string('status', 30)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['exercise_id', 'status']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('storage_key', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->uuid('uploaded_by')->nullable();
            $table->timestampTz('uploaded_at');
            $table->string('signature_status', 30)->default('none');
            $table->timestamps();

            $table->unique(['document_id', 'version_no']);
        });

        Schema::create('document_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->restrictOnDelete();
            $table->string('entity_type', 60);
            $table->uuid('entity_id');
            $table->string('relation_type', 30)->default('attachment');
            $table->boolean('is_mandatory')->default(false);
            $table->timestamps();

            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->timestampTz('occurred_at');
            $table->uuid('user_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('action', 60);
            $table->string('entity_type', 60)->nullable();
            $table->uuid('entity_id')->nullable();
            $table->uuid('exercise_id')->nullable();
            $table->jsonb('before_data')->nullable();
            $table->jsonb('after_data')->nullable();
            $table->ipAddress('ip')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->text('hash_chain')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'occurred_at']);
            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('status_histories', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 60);
            $table->uuid('entity_id');
            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->uuid('changed_by')->nullable();
            $table->timestampTz('changed_at');
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['entity_type', 'entity_id', 'changed_at']);
        });

        Schema::create('login_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id')->nullable();
            $table->string('email_attempted', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->boolean('successful')->default(false);
            $table->string('failure_reason', 60)->nullable();
            $table->timestampTz('logged_at');
            $table->timestamps();

            $table->index(['user_id', 'logged_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_logs');
        Schema::dropIfExists('status_histories');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('document_links');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('document_types');
        Schema::dropIfExists('workflow_actions');
        Schema::dropIfExists('workflow_instances');
        Schema::dropIfExists('workflow_steps');
        Schema::dropIfExists('workflow_models');
    }
};

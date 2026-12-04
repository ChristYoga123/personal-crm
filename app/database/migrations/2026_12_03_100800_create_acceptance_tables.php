<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('milestones', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUlid('payment_term_id')->nullable()->constrained('payment_terms')->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('position');
            $table->date('due_date')->nullable();
            $table->timestamps();
        });
        Schema::create('milestone_features', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('milestone_id')->constrained('milestones')->cascadeOnDelete();
            $table->ulid('feature_lineage_key');
            $table->timestamps();
            $table->unique(['milestone_id', 'feature_lineage_key']);
        });
        Schema::create('acceptance_submissions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('milestone_id')->constrained('milestones')->cascadeOnDelete();
            $table->foreignUlid('prd_version_id')->constrained('prd_versions')->restrictOnDelete();
            $table->string('staging_url', 2048);
            $table->unsignedInteger('period_days');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->string('notification_status', 32)->default('antre');
            $table->string('status', 32)->default('menunggu');
            $table->timestamp('responded_at')->nullable();
            $table->foreignUlid('responded_by_pic_id')->nullable()->constrained('pics')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'deadline_at']);
        });
        Schema::create('acceptance_rejections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('acceptance_submission_id')->constrained('acceptance_submissions')->cascadeOnDelete();
            $table->ulid('ac_lineage_key');
            $table->text('reason');
            $table->foreignUlid('recording_id')->nullable()->constrained('ticket_recordings')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('basts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('acceptance_submission_id')->constrained('acceptance_submissions')->restrictOnDelete();
            $table->string('number');
            $table->unsignedInteger('revision')->default(0);
            $table->string('basis', 32);
            $table->boolean('has_contract_basis')->default(true);
            $table->string('baseline_hash', 64);
            $table->string('prd_chain_hash', 64);
            $table->json('exclusions_snapshot');
            $table->date('warranty_starts_on');
            $table->date('warranty_ends_on')->nullable();
            $table->foreignUlid('pdf_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('content_sha256', 64);
            $table->timestamp('issued_at');
            $table->timestamps();
            $table->unique(['number', 'revision']);
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->restrictOnDelete();
            $table->string('number')->nullable();
            $table->string('status', 32)->default('draf');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->bigInteger('total')->default(0);
            $table->text('cancel_reason')->nullable();
            $table->foreignUlid('pdf_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->timestamps();
            $table->unique('number');
        });
        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('kind', 32);
            $table->string('description');
            $table->bigInteger('amount');
            $table->foreignUlid('payment_term_id')->nullable()->constrained('payment_terms')->nullOnDelete();
            $table->foreignUlid('bast_id')->nullable()->constrained('basts')->restrictOnDelete();
            $table->foreignUlid('ticket_id')->nullable()->constrained('tickets')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->bigInteger('amount');
            $table->foreignUlid('proof_file_id')->constrained('files')->restrictOnDelete();
            $table->foreignUlid('uploaded_by_pic_id')->constrained('pics')->restrictOnDelete();
            $table->timestamp('uploaded_at');
            $table->foreignUlid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('basts');
        Schema::dropIfExists('acceptance_rejections');
        Schema::dropIfExists('acceptance_submissions');
        Schema::dropIfExists('milestone_features');
        Schema::dropIfExists('milestones');
    }
};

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
        Schema::create('tickets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('source', 32)->default('portal');
            $table->ulidMorphs('reporter');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type', 32)->default('belum_triase');
            $table->string('severity', 32)->nullable();
            $table->string('status', 32)->default('baru');
            $table->string('close_reason', 32)->nullable();
            $table->string('cr_decision', 32)->nullable();
            $table->bigInteger('estimate_amount')->nullable();
            $table->unsignedInteger('timeline_impact_days')->nullable();
            $table->foreignUlid('duplicate_of_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->text('resolution_evidence')->nullable();
            $table->string('resolution_environment')->nullable();
            $table->timestamp('waiting_since')->nullable();
            $table->timestamp('auto_close_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedInteger('reopen_count')->default(0);
            $table->boolean('needs_ac_review')->default(false);
            $table->timestamp('triaged_at')->nullable();
            $table->foreignUlid('triaged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
            $table->index(['status', 'auto_close_at']);
        });
        Schema::create('ticket_ac', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->ulid('ac_lineage_key');
            $table->timestamps();
            $table->unique(['ticket_id', 'ac_lineage_key']);
            $table->index('ac_lineage_key');
        });
        Schema::create('ticket_recordings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->json('steps');
            $table->json('technical');
            $table->foreignUlid('video_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('idempotency_key');
            $table->timestamps();
            $table->unique('idempotency_key');
        });
        Schema::create('ticket_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->string('action');
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->nullableUlidMorphs('actor');
            $table->text('note')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });
        Schema::create('board_columns', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('position');
            $table->boolean('is_done_column')->default(false);
            $table->timestamps();
        });
        Schema::create('tasks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUlid('board_column_id')->constrained('board_columns')->restrictOnDelete();
            $table->string('rank');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('description_source', 32)->default('manual');
            $table->foreignUlid('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->ulid('ac_lineage_key')->nullable();
            $table->boolean('is_unscheduled')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->foreignUlid('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['board_column_id', 'rank']);
            $table->index('ac_lineage_key');
        });
        Schema::create('task_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->string('action');
            $table->foreignUlid('from_column_id')->nullable()->constrained('board_columns')->nullOnDelete();
            $table->foreignUlid('to_column_id')->nullable()->constrained('board_columns')->nullOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });
        Schema::create('test_cases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->ulid('ac_lineage_key');
            $table->string('title');
            $table->text('steps')->nullable();
            $table->boolean('needs_review')->default(false);
            $table->timestamps();
            $table->index('ac_lineage_key');
        });
        Schema::create('test_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('test_case_id')->constrained('test_cases')->cascadeOnDelete();
            $table->string('result', 32);
            $table->text('reason')->nullable();
            $table->timestamp('run_at');
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('evidences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulidMorphs('evidenceable');
            $table->foreignUlid('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('url', 2048)->nullable();
            $table->text('note')->nullable();
            $table->ulidMorphs('created_by');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('evidences');
        Schema::dropIfExists('test_runs');
        Schema::dropIfExists('test_cases');
        Schema::dropIfExists('task_events');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('board_columns');
        Schema::dropIfExists('ticket_events');
        Schema::dropIfExists('ticket_recordings');
        Schema::dropIfExists('ticket_ac');
        Schema::dropIfExists('tickets');
    }
};

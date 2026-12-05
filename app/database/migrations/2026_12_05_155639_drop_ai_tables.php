<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The in-app AI features are gone: PRDs are drafted by an outside AI and imported as CSV instead.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('prd_ai_proposals');
        Schema::dropIfExists('prd_ai_messages');
        Schema::dropIfExists('ai_runs');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('ai_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('purpose');
            $table->nullableUlidMorphs('subject');
            $table->string('provider');
            $table->string('model');
            $table->string('input_sha256', 64);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->bigInteger('cost')->default(0);
            $table->string('status', 32);
            $table->text('error')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('prd_ai_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_version_id')->constrained('prd_versions')->cascadeOnDelete();
            $table->string('role', 16);
            $table->longText('content')->nullable();
            $table->json('payload');
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['prd_version_id', 'created_at']);
        });

        Schema::create('prd_ai_proposals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_version_id')->constrained('prd_versions')->cascadeOnDelete();
            $table->foreignUlid('prd_ai_message_id')->constrained('prd_ai_messages')->cascadeOnDelete();
            $table->string('type', 32);
            $table->json('payload');
            $table->string('status', 16)->default('menunggu');
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['prd_version_id', 'status']);
        });
    }
};

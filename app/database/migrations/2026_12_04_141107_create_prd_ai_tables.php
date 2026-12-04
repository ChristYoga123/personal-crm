<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The PRD assistant's conversation per PRD version, and the changes it proposes for an admin to apply (M11).
     */
    public function up(): void
    {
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

    public function down(): void
    {
        Schema::dropIfExists('prd_ai_proposals');
        Schema::dropIfExists('prd_ai_messages');
    }
};

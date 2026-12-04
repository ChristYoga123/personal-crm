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
        Schema::create('message_templates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code');
            $table->string('channel', 32);
            $table->unsignedInteger('version');
            $table->string('subject')->nullable();
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code', 'channel', 'version']);
        });
        Schema::create('outbox_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('idempotency_key');
            $table->string('channel', 32);
            $table->foreignUlid('message_template_id')->constrained('message_templates')->restrictOnDelete();
            $table->foreignUlid('recipient_pic_id')->nullable()->constrained('pics')->nullOnDelete();
            $table->string('to_address');
            $table->json('payload');
            $table->string('body_sha256', 64);
            $table->string('status', 32)->default('antre');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('scheduled_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->unique('idempotency_key');
            $table->index(['status', 'scheduled_at']);
        });
        Schema::create('audit_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('actor_type');
            $table->ulid('actor_id')->nullable();
            $table->string('action');
            $table->ulidMorphs('subject');
            $table->foreignUlid('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['project_id', 'occurred_at']);
        });
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('doc_type');
            $table->unsignedInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->string('format');
            $table->timestamps();
            $table->unique(['doc_type', 'year']);
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('outbox_messages');
        Schema::dropIfExists('message_templates');
    }
};

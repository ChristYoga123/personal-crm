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
        Schema::create('comments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_version_id')->constrained('prd_versions')->cascadeOnDelete();
            $table->ulidMorphs('commentable');
            $table->ulid('target_lineage_key')->nullable();
            $table->foreignUlid('parent_id')->nullable()->constrained('comments')->cascadeOnDelete();
            $table->ulidMorphs('author');
            $table->text('body');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignUlid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('target_lineage_key');
        });
        Schema::create('forum_threads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('title');
            $table->string('label', 32)->default('umum');
            $table->string('status', 32)->default('terbuka');
            $table->string('processed_action', 32)->nullable();
            $table->text('processed_reason')->nullable();
            $table->nullableUlidMorphs('linked');
            $table->ulidMorphs('author');
            $table->timestamps();
        });
        Schema::create('forum_posts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('forum_thread_id')->constrained('forum_threads')->cascadeOnDelete();
            $table->ulidMorphs('author');
            $table->text('body');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('forum_posts');
        Schema::dropIfExists('forum_threads');
        Schema::dropIfExists('comments');
    }
};

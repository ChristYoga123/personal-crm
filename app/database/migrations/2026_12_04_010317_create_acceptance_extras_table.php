<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bonus work delivered with a milestone: shown to the client, never blocks acceptance.
     */
    public function up(): void
    {
        Schema::create('acceptance_extras', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('acceptance_submission_id')->constrained('acceptance_submissions')->cascadeOnDelete();
            $table->foreignUlid('forum_thread_id')->constrained('forum_threads')->restrictOnDelete();
            $table->text('client_note')->nullable();
            $table->timestamp('client_noted_at')->nullable();
            $table->timestamps();
            $table->unique(['acceptance_submission_id', 'forum_thread_id'], 'acceptance_extras_submission_thread_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('acceptance_extras');
    }
};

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
        Schema::create('briefs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('title');
            $table->longText('body')->nullable();
            $table->timestamp('meeting_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('brief_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('brief_id')->constrained('briefs')->cascadeOnDelete();
            $table->text('text');
            $table->string('kind', 32)->default('catatan');
            $table->boolean('is_published')->default(false);
            $table->foreignUlid('imported_to_feature_id')->nullable()->constrained('prd_features')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('brief_items');
        Schema::dropIfExists('briefs');
    }
};

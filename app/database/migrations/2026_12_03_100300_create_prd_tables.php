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
        Schema::create('prds', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->ulid('current_version_id')->nullable();
            $table->timestamps();
            $table->unique('project_id');
        });
        Schema::create('prd_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_id')->constrained('prds')->cascadeOnDelete();
            $table->string('label', 16);
            $table->unsignedInteger('major');
            $table->unsignedInteger('minor');
            $table->string('status', 32)->default('draf');
            $table->text('superseded_reason')->nullable();
            $table->json('payload_json')->nullable();
            $table->string('content_sha256', 64)->nullable();
            $table->string('prev_chain_hash', 64)->nullable();
            $table->string('chain_hash', 64)->nullable();
            $table->foreignUlid('pdf_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->timestamp('sent_for_review_at')->nullable();
            $table->timestamp('proposed_final_at')->nullable();
            $table->timestamp('sealed_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['prd_id', 'major', 'minor']);
        });
        Schema::create('prd_features', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_version_id')->constrained('prd_versions')->cascadeOnDelete();
            $table->ulid('lineage_key');
            $table->unsignedInteger('position');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 32)->default('incomplete');
            $table->timestamps();
            $table->unique(['prd_version_id', 'lineage_key']);
        });
        Schema::create('prd_variables', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_feature_id')->constrained('prd_features')->cascadeOnDelete();
            $table->ulid('lineage_key');
            $table->unsignedInteger('position');
            $table->string('name');
            $table->text('question')->nullable();
            $table->timestamps();
            $table->unique(['prd_feature_id', 'lineage_key']);
        });
        Schema::create('prd_values', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_variable_id')->constrained('prd_variables')->cascadeOnDelete();
            $table->ulid('lineage_key');
            $table->unsignedInteger('position');
            $table->string('value_label');
            $table->text('decision')->nullable();
            $table->string('verification_method')->nullable();
            $table->text('exclusion_reason')->nullable();
            $table->foreignUlid('decided_by_pic_id')->nullable()->constrained('pics')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('ac_code', 32)->nullable();
            $table->timestamps();
            $table->unique(['prd_variable_id', 'lineage_key']);
            $table->index('lineage_key');
        });
        Schema::create('client_questions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_value_id')->constrained('prd_values')->cascadeOnDelete();
            $table->json('options');
            $table->string('status', 32)->default('terbuka');
            $table->string('answer_option')->nullable();
            $table->text('answer_text')->nullable();
            $table->foreignUlid('answered_by_pic_id')->nullable()->constrained('pics')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->unique('prd_value_id');
        });
        Schema::create('prd_scope_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_version_id')->constrained('prd_versions')->cascadeOnDelete();
            $table->ulid('lineage_key');
            $table->unsignedInteger('position');
            $table->string('type', 32)->default('tidak_dikerjakan');
            $table->text('text');
            $table->bigInteger('estimate_min')->nullable();
            $table->bigInteger('estimate_max')->nullable();
            $table->foreignUlid('moved_to_feature_id')->nullable()->constrained('prd_features')->nullOnDelete();
            $table->timestamps();
            $table->unique(['prd_version_id', 'lineage_key']);
        });
        Schema::create('prd_nfrs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('prd_version_id')->constrained('prd_versions')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('category');
            $table->text('statement');
            $table->string('threshold')->nullable();
            $table->string('measurement')->nullable();
            $table->timestamps();
        });
        Schema::create('approvals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulidMorphs('approvable');
            $table->string('party', 32);
            $table->foreignUlid('pic_id')->nullable()->constrained('pics')->restrictOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('consent_text');
            $table->string('consent_text_sha256', 64);
            $table->string('content_sha256', 64);
            $table->string('chain_hash', 64)->nullable();
            $table->string('ip', 45);
            $table->text('user_agent');
            $table->timestamp('approved_at');
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('prd_nfrs');
        Schema::dropIfExists('prd_scope_items');
        Schema::dropIfExists('client_questions');
        Schema::dropIfExists('prd_values');
        Schema::dropIfExists('prd_variables');
        Schema::dropIfExists('prd_features');
        Schema::dropIfExists('prd_versions');
        Schema::dropIfExists('prds');
    }
};

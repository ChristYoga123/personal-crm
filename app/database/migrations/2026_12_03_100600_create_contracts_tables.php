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
        Schema::create('clauses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code');
            $table->string('title');
            $table->boolean('is_required')->default(false);
            $table->string('risk_level', 32)->default('rendah');
            $table->ulid('current_version_id')->nullable();
            $table->timestamps();
            $table->unique('code');
        });
        Schema::create('clause_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('clause_id')->constrained('clauses')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('body');
            $table->json('variables_schema')->nullable();
            $table->string('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['clause_id', 'version']);
        });
        Schema::create('contracts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('template_code');
            $table->ulid('current_version_id')->nullable();
            $table->timestamps();
        });
        Schema::create('contract_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('contract_id')->constrained('contracts')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 32)->default('draf');
            $table->foreignUlid('prd_version_id')->constrained('prd_versions')->restrictOnDelete();
            $table->string('prd_chain_hash', 64);
            $table->json('payload_json')->nullable();
            $table->string('content_sha256', 64)->nullable();
            $table->string('prev_chain_hash', 64)->nullable();
            $table->string('chain_hash', 64)->nullable();
            $table->foreignUlid('pdf_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->timestamp('sealed_at')->nullable();
            $table->timestamps();
            $table->unique(['contract_id', 'version']);
        });
        Schema::create('contract_clauses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('contract_version_id')->constrained('contract_versions')->cascadeOnDelete();
            $table->foreignUlid('clause_version_id')->constrained('clause_versions')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->json('variables')->nullable();
            $table->longText('rendered_text');
            $table->text('waived_reason')->nullable();
            $table->string('source', 32)->default('pustaka');
            $table->boolean('needs_lawyer_review')->default(false);
            $table->timestamps();
        });
        Schema::create('baselines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignUlid('prd_version_id')->constrained('prd_versions')->restrictOnDelete();
            $table->foreignUlid('contract_version_id')->nullable()->constrained('contract_versions')->restrictOnDelete();
            $table->bigInteger('contract_value');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('baseline_hash', 64);
            $table->timestamp('locked_at');
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });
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
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_runs');
        Schema::dropIfExists('baselines');
        Schema::dropIfExists('contract_clauses');
        Schema::dropIfExists('contract_versions');
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('clause_versions');
        Schema::dropIfExists('clauses');
    }
};

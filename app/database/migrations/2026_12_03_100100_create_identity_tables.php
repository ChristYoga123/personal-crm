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
        Schema::create('clients', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('npwp')->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('pics', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('whatsapp')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['client_id', 'email']);
        });
        Schema::create('projects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('client_id')->constrained('clients')->restrictOnDelete();
            $table->string('name');
            $table->string('code');
            $table->string('status', 32)->default('draft');
            $table->bigInteger('contract_value')->default(0);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('needs_price_review')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique('code');
        });
        Schema::create('project_pic', function (Blueprint $table) {
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUlid('pic_id')->constrained('pics')->cascadeOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->primary(['project_id', 'pic_id']);
        });
        Schema::create('magic_links', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('pic_id')->constrained('pics')->cascadeOnDelete();
            $table->string('token_hash', 64);
            $table->string('purpose', 32)->default('login');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
            $table->unique('token_hash');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('magic_links');
        Schema::dropIfExists('project_pic');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('pics');
        Schema::dropIfExists('clients');
    }
};

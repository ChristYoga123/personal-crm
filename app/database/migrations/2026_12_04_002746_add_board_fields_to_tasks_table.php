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
        Schema::table('tasks', function (Blueprint $table) {
            $table->ulid('feature_lineage_key')->nullable()->after('ac_lineage_key');
            $table->string('type', 32)->default('fitur')->after('title');
            $table->string('priority', 32)->default('sedang')->after('type');
            $table->date('due_date')->nullable()->after('priority');
            $table->index('feature_lineage_key');
        });

        Schema::create('task_checklist_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->ulid('ac_lineage_key')->nullable();
            $table->text('label');
            $table->boolean('is_done')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index('ac_lineage_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_checklist_items');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['feature_lineage_key']);
            $table->dropColumn(['feature_lineage_key', 'type', 'priority', 'due_date']);
        });
    }
};

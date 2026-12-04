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
        Schema::table('acceptance_submissions', function (Blueprint $table) {
            $table->text('access_notes')->nullable()->after('staging_url');
        });

        Schema::table('evidences', function (Blueprint $table) {
            $table->ulid('ac_lineage_key')->nullable()->after('evidenceable_id');
            $table->index('ac_lineage_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('evidences', function (Blueprint $table) {
            $table->dropIndex(['ac_lineage_key']);
            $table->dropColumn('ac_lineage_key');
        });

        Schema::table('acceptance_submissions', function (Blueprint $table) {
            $table->dropColumn('access_notes');
        });
    }
};

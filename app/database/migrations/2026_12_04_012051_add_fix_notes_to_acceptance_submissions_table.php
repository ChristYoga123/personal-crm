<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What was fixed since the previous, rejected round.
     */
    public function up(): void
    {
        Schema::table('acceptance_submissions', function (Blueprint $table) {
            $table->text('fix_notes')->nullable()->after('access_notes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('acceptance_submissions', function (Blueprint $table) {
            $table->dropColumn('fix_notes');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Change requests carry a price, are delivered with a milestone and billed from its BAST.
     */
    public function up(): void
    {
        Schema::table('forum_threads', function (Blueprint $table) {
            $table->bigInteger('cr_amount')->nullable()->after('done_criteria');
        });

        Schema::table('acceptance_extras', function (Blueprint $table) {
            $table->string('kind', 32)->default('bonus')->after('forum_thread_id');
        });

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->foreignUlid('forum_thread_id')->nullable()->after('ticket_id')->constrained('forum_threads')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('forum_thread_id');
        });

        Schema::table('acceptance_extras', function (Blueprint $table) {
            $table->dropColumn('kind');
        });

        Schema::table('forum_threads', function (Blueprint $table) {
            $table->dropColumn('cr_amount');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Milestone plan: which payment term each PRD feature is billed under.
     */
    public function up(): void
    {
        Schema::table('prd_features', function (Blueprint $table) {
            $table->foreignUlid('payment_term_id')->nullable()->after('status')->constrained('payment_terms')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('prd_features', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_term_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contract number (issued when first sent to the client) and the editable draft data (parties, forum, penalty).
     */
    public function up(): void
    {
        Schema::table('contract_versions', function (Blueprint $table) {
            $table->string('number')->nullable()->after('version');
            $table->json('draft_data')->nullable()->after('prd_chain_hash');
            $table->text('revision_note')->nullable()->after('draft_data');
            $table->timestamp('sent_at')->nullable()->after('revision_note');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contract_versions', function (Blueprint $table) {
            $table->dropColumn(['number', 'draft_data', 'revision_note', 'sent_at']);
        });
    }
};

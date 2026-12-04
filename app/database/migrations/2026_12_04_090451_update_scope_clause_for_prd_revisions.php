<?php

use App\Models\Clause;
use App\Support\DefaultClauses;
use Illuminate\Database\Migrations\Migration;

/**
 * The scope clause now says sealed PRD revisions become Lampiran A without an amendment. Libraries that still carry
 * an older default text get a new clause version; sealed contracts keep the text they were sealed with.
 */
return new class extends Migration
{
    public function up(): void
    {
        $clause = Clause::query()->where('code', 'PSL-03')->first();
        $body = collect(DefaultClauses::all())->firstWhere('code', 'PSL-03')['body'] ?? null;

        if ($clause === null || $body === null || str_contains((string) $clause->currentVersion?->body, 'tanpa perlu amandemen')) {
            return;
        }

        $clause->revise($body);
    }

    public function down(): void
    {
        //
    }
};

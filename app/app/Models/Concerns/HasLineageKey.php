<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Gives a PRD item a lineage key that is copied, not regenerated, when a new version is made,
 * so tickets, tasks and evidence keep pointing at "the same" item across versions.
 */
trait HasLineageKey
{
    public static function bootHasLineageKey(): void
    {
        static::creating(function (self $model): void {
            $model->lineage_key ??= (string) Str::ulid();
        });
    }
}

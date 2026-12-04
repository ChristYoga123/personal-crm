<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Rows of models using this trait can be inserted but never updated or deleted.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function (): never {
            throw new LogicException(static::class.' is append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException(static::class.' is append-only and cannot be deleted.');
        });
    }
}

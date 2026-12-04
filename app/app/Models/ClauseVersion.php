<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['clause_id', 'version', 'body', 'variables_schema', 'reviewed_by', 'reviewed_at'])]
class ClauseVersion extends Model
{
    use HasUlids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'variables_schema' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Clause, $this>
     */
    public function clause(): BelongsTo
    {
        return $this->belongsTo(Clause::class, 'clause_id');
    }

    /**
     * @return HasMany<ContractClause, $this>
     */
    public function contractClauses(): HasMany
    {
        return $this->hasMany(ContractClause::class, 'clause_version_id');
    }
}

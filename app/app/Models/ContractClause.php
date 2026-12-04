<?php

namespace App\Models;

use App\Enums\ClauseSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['contract_version_id', 'clause_version_id', 'position', 'variables', 'rendered_text', 'waived_reason', 'source', 'needs_lawyer_review'])]
class ContractClause extends Model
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
            'position' => 'integer',
            'variables' => 'array',
            'source' => ClauseSource::class,
            'needs_lawyer_review' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ContractVersion, $this>
     */
    public function contractVersion(): BelongsTo
    {
        return $this->belongsTo(ContractVersion::class, 'contract_version_id');
    }

    /**
     * @return BelongsTo<ClauseVersion, $this>
     */
    public function clauseVersion(): BelongsTo
    {
        return $this->belongsTo(ClauseVersion::class, 'clause_version_id');
    }
}

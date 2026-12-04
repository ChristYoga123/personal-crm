<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'number', 'prd_version_id', 'contract_version_id', 'contract_value', 'start_date', 'end_date', 'baseline_hash', 'locked_at'])]
class Baseline extends Model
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
            'number' => 'integer',
            'contract_value' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * @return BelongsTo<PrdVersion, $this>
     */
    public function prdVersion(): BelongsTo
    {
        return $this->belongsTo(PrdVersion::class, 'prd_version_id');
    }

    /**
     * @return BelongsTo<ContractVersion, $this>
     */
    public function contractVersion(): BelongsTo
    {
        return $this->belongsTo(ContractVersion::class, 'contract_version_id');
    }
}

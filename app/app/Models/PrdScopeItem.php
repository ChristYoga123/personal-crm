<?php

namespace App\Models;

use App\Enums\ScopeItemType;
use App\Models\Concerns\HasLineageKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['prd_version_id', 'lineage_key', 'position', 'type', 'text', 'estimate_min', 'estimate_max', 'moved_to_feature_id'])]
class PrdScopeItem extends Model
{
    use HasLineageKey, HasUlids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'type' => ScopeItemType::class,
            'estimate_min' => 'integer',
            'estimate_max' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PrdVersion, $this>
     */
    public function prdVersion(): BelongsTo
    {
        return $this->belongsTo(PrdVersion::class, 'prd_version_id');
    }

    /**
     * @return BelongsTo<PrdFeature, $this>
     */
    public function movedToFeature(): BelongsTo
    {
        return $this->belongsTo(PrdFeature::class, 'moved_to_feature_id');
    }
}

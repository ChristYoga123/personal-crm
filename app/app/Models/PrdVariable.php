<?php

namespace App\Models;

use App\Models\Concerns\HasLineageKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['prd_feature_id', 'lineage_key', 'position', 'name', 'question'])]
class PrdVariable extends Model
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
        ];
    }

    /**
     * @return BelongsTo<PrdFeature, $this>
     */
    public function prdFeature(): BelongsTo
    {
        return $this->belongsTo(PrdFeature::class, 'prd_feature_id');
    }

    /**
     * @return HasMany<PrdValue, $this>
     */
    public function prdValues(): HasMany
    {
        return $this->hasMany(PrdValue::class, 'prd_variable_id');
    }
}

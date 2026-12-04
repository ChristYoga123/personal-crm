<?php

namespace App\Models;

use App\Enums\PrdFeatureStatus;
use App\Models\Concerns\HasLineageKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['prd_version_id', 'lineage_key', 'position', 'title', 'description', 'status', 'payment_term_id'])]
class PrdFeature extends Model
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
            'status' => PrdFeatureStatus::class,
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
     * @return HasMany<PrdVariable, $this>
     */
    public function prdVariables(): HasMany
    {
        return $this->hasMany(PrdVariable::class, 'prd_feature_id');
    }

    /**
     * @return BelongsTo<PaymentTerm, $this>
     */
    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }
}

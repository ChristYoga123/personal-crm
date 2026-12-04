<?php

namespace App\Models;

use App\Enums\BriefItemKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['brief_id', 'text', 'kind', 'is_published', 'imported_to_feature_id'])]
class BriefItem extends Model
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
            'kind' => BriefItemKind::class,
            'is_published' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Brief, $this>
     */
    public function brief(): BelongsTo
    {
        return $this->belongsTo(Brief::class, 'brief_id');
    }

    /**
     * @return BelongsTo<PrdFeature, $this>
     */
    public function importedToFeature(): BelongsTo
    {
        return $this->belongsTo(PrdFeature::class, 'imported_to_feature_id');
    }
}

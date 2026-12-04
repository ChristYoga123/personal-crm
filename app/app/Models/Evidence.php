<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['evidenceable_type', 'evidenceable_id', 'ac_lineage_key', 'file_id', 'url', 'note', 'created_by_type', 'created_by_id'])]
#[Table('evidences')]
class Evidence extends Model
{
    use HasUlids;

    /**
     * @return MorphTo<Model, $this>
     */
    public function evidenceable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }
}

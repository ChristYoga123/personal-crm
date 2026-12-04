<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'current_version_id'])]
#[Table('prds')]
class Prd extends Model
{
    use HasUlids;

    /**
     * @return BelongsTo<PrdVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(PrdVersion::class, 'current_version_id');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * @return HasMany<PrdVersion, $this>
     */
    public function prdVersions(): HasMany
    {
        return $this->hasMany(PrdVersion::class, 'prd_id');
    }
}

<?php

namespace App\Models;

use App\Enums\ContractVersionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'template_code', 'current_version_id'])]
class Contract extends Model
{
    use HasUlids;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * @return HasMany<ContractVersion, $this>
     */
    public function contractVersions(): HasMany
    {
        return $this->hasMany(ContractVersion::class, 'contract_id');
    }

    /**
     * The newest version: the one being drafted, reviewed, or the latest sealed.
     */
    public function latestVersion(): ?ContractVersion
    {
        return $this->contractVersions()->where('status', '!=', ContractVersionStatus::Superseded)->orderByDesc('version')->first();
    }
}

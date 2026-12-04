<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Support\DefaultClauses;
use App\Enums\ClauseRiskLevel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'title', 'is_required', 'risk_level', 'current_version_id'])]
class Clause extends Model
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
            'is_required' => 'boolean',
            'risk_level' => ClauseRiskLevel::class,
        ];
    }

    /**
     * @return HasMany<ClauseVersion, $this>
     */
    public function clauseVersions(): HasMany
    {
        return $this->hasMany(ClauseVersion::class, 'clause_id');
    }

    /**
     * @return BelongsTo<ClauseVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(ClauseVersion::class, 'current_version_id');
    }

    /**
     * Fill the library with the starter clauses the first time it is needed.
     */
    public static function ensureDefaults(): void
    {
        if (self::query()->exists()) {
            return;
        }

        DB::transaction(function (): void {
            foreach (DefaultClauses::all() as $default) {
                $clause = self::query()->create(Arr::except($default, 'body'));
                $clause->revise($default['body']);
            }
        });
    }

    /**
     * Changing the text makes a new version; older versions stay for contracts that used them (AC-M10-07).
     */
    public function revise(string $body, ?string $reviewedBy = null): ClauseVersion
    {
        $current = $this->currentVersion;

        if ($current !== null && $current->body === $body && $reviewedBy === null) {
            return $current;
        }

        return DB::transaction(function () use ($body, $reviewedBy, $current): ClauseVersion {
            $version = $this->clauseVersions()->create([
                'version' => ((int) $current?->version) + 1,
                'body' => $body,
                'reviewed_by' => $reviewedBy ?? ($current?->body === $body ? $current?->reviewed_by : null),
                'reviewed_at' => $reviewedBy !== null ? now() : ($current?->body === $body ? $current?->reviewed_at : null),
            ]);

            $this->update(['current_version_id' => $version->getKey()]);
            $this->setRelation('currentVersion', $version);

            return $version;
        });
    }

    public function needsLawyerReview(): bool
    {
        return $this->risk_level === ClauseRiskLevel::Tinggi && $this->currentVersion?->reviewed_at === null;
    }
}

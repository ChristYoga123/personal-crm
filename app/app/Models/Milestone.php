<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'payment_term_id', 'name', 'position', 'due_date'])]
class Milestone extends Model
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
            'due_date' => 'date',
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
     * @return BelongsTo<PaymentTerm, $this>
     */
    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class, 'payment_term_id');
    }

    /**
     * @return HasMany<MilestoneFeature, $this>
     */
    public function milestoneFeatures(): HasMany
    {
        return $this->hasMany(MilestoneFeature::class, 'milestone_id');
    }

    /**
     * @return HasMany<AcceptanceSubmission, $this>
     */
    public function acceptanceSubmissions(): HasMany
    {
        return $this->hasMany(AcceptanceSubmission::class, 'milestone_id');
    }
}

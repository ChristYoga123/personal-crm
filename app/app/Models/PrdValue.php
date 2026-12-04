<?php

namespace App\Models;

use App\Models\Concerns\HasLineageKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['prd_variable_id', 'lineage_key', 'position', 'value_label', 'decision', 'verification_method', 'exclusion_reason', 'decided_by_pic_id', 'decided_at', 'ac_code'])]
class PrdValue extends Model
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
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PrdVariable, $this>
     */
    public function prdVariable(): BelongsTo
    {
        return $this->belongsTo(PrdVariable::class, 'prd_variable_id');
    }

    /**
     * @return BelongsTo<Pic, $this>
     */
    public function decidedByPic(): BelongsTo
    {
        return $this->belongsTo(Pic::class, 'decided_by_pic_id');
    }

    /**
     * The question sent to the client when the admin cannot decide this value alone.
     *
     * @return HasOne<ClientQuestion, $this>
     */
    public function clientQuestion(): HasOne
    {
        return $this->hasOne(ClientQuestion::class, 'prd_value_id');
    }

    /**
     * A value with a decision and no exclusion reason is one acceptance criterion.
     */
    public function isAcceptanceCriterion(): bool
    {
        return filled($this->decision) && blank($this->exclusion_reason);
    }

    /**
     * The acceptance criterion sentence built from feature, variable, value and decision.
     */
    public function acceptanceCriterionText(): ?string
    {
        if (! $this->isAcceptanceCriterion()) {
            return null;
        }

        $variable = $this->prdVariable;
        $feature = $variable->prdFeature;

        return sprintf(
            'Dengan kondisi %s = %s, ketika %s dijalankan, maka %s.',
            mb_strtolower($variable->name),
            $this->value_label,
            mb_strtolower($feature->title),
            rtrim(trim((string) $this->decision), '.'),
        );
    }

    /**
     * A value is ambiguous until it is decided or excluded with a reason.
     */
    public function isAmbiguous(): bool
    {
        return blank($this->decision) && blank($this->exclusion_reason);
    }
}

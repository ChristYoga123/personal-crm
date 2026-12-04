<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One turn of the PRD assistant conversation; `payload` is the message exactly as sent to the AI API.
 */
#[Fillable(['prd_version_id', 'role', 'content', 'payload', 'prompt_tokens', 'completion_tokens', 'created_by'])]
class PrdAiMessage extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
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
     * @return HasMany<PrdAiProposal, $this>
     */
    public function proposals(): HasMany
    {
        return $this->hasMany(PrdAiProposal::class, 'prd_ai_message_id');
    }
}

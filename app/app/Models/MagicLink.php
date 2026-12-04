<?php

namespace App\Models;

use App\Enums\MagicLinkPurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pic_id', 'token_hash', 'purpose', 'expires_at', 'used_at', 'ip', 'user_agent'])]
class MagicLink extends Model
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
            'purpose' => MagicLinkPurpose::class,
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Pic, $this>
     */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(Pic::class, 'pic_id');
    }
}

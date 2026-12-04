<?php

namespace App\Models;

use App\Enums\ForumProcessedAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request delivered with a milestone: a bonus (never billed, never blocks acceptance)
 * or a change request (billed from the BAST).
 */
#[Fillable(['acceptance_submission_id', 'forum_thread_id', 'kind', 'client_note', 'client_noted_at'])]
class AcceptanceExtra extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'client_noted_at' => 'datetime',
            'kind' => ForumProcessedAction::class,
        ];
    }

    /**
     * @return BelongsTo<AcceptanceSubmission, $this>
     */
    public function acceptanceSubmission(): BelongsTo
    {
        return $this->belongsTo(AcceptanceSubmission::class);
    }

    /**
     * @return BelongsTo<ForumThread, $this>
     */
    public function forumThread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class);
    }
}

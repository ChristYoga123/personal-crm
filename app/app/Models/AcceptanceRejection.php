<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['acceptance_submission_id', 'ac_lineage_key', 'reason', 'recording_id'])]
class AcceptanceRejection extends Model
{
    use HasUlids;

    /**
     * @return BelongsTo<AcceptanceSubmission, $this>
     */
    public function acceptanceSubmission(): BelongsTo
    {
        return $this->belongsTo(AcceptanceSubmission::class, 'acceptance_submission_id');
    }

    /**
     * @return BelongsTo<TicketRecording, $this>
     */
    public function recording(): BelongsTo
    {
        return $this->belongsTo(TicketRecording::class, 'recording_id');
    }
}

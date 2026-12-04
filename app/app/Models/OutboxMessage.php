<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\OutboxStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['idempotency_key', 'channel', 'message_template_id', 'recipient_pic_id', 'to_address', 'payload', 'body_sha256', 'status', 'attempts', 'last_error', 'scheduled_at', 'sent_at', 'delivered_at'])]
class OutboxMessage extends Model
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
            'channel' => MessageChannel::class,
            'payload' => 'array',
            'status' => OutboxStatus::class,
            'attempts' => 'integer',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<MessageTemplate, $this>
     */
    public function messageTemplate(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    /**
     * @return BelongsTo<Pic, $this>
     */
    public function recipientPic(): BelongsTo
    {
        return $this->belongsTo(Pic::class, 'recipient_pic_id');
    }
}

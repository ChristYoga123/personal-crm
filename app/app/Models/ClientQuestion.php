<?php

namespace App\Models;

use App\Enums\ClientQuestionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

#[Fillable(['prd_value_id', 'options', 'status', 'answer_option', 'answer_text', 'answered_by_pic_id', 'answered_at'])]
class ClientQuestion extends Model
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
            'options' => 'array',
            'status' => ClientQuestionStatus::class,
            'answered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PrdValue, $this>
     */
    public function prdValue(): BelongsTo
    {
        return $this->belongsTo(PrdValue::class, 'prd_value_id');
    }

    /**
     * @return BelongsTo<Pic, $this>
     */
    public function answeredByPic(): BelongsTo
    {
        return $this->belongsTo(Pic::class, 'answered_by_pic_id');
    }

    /**
     * Record the PIC's answer. A chosen option becomes the decision in the next draft;
     * a free-text answer must still be worded by the admin (AC-M08-07/08).
     */
    public function answer(Pic $pic, ?string $option, ?string $text): void
    {
        throw_if(blank($option) && blank($text), InvalidArgumentException::class, 'Jawaban kosong.');
        throw_if(filled($option) && ! in_array($option, $this->options, true), InvalidArgumentException::class, 'Opsi tidak dikenal.');

        $this->update([
            'status' => ClientQuestionStatus::Dijawab,
            'answer_option' => $option,
            'answer_text' => $text,
            'answered_by_pic_id' => $pic->getKey(),
            'answered_at' => now(),
        ]);
    }

    /**
     * Copy a chosen option into an undecided value of the next draft.
     */
    public function applyAnswerTo(PrdValue $value): void
    {
        if ($this->status !== ClientQuestionStatus::Dijawab || blank($this->answer_option) || ! $value->isAmbiguous()) {
            return;
        }

        $value->fill([
            'decision' => $this->answer_option,
            'decided_by_pic_id' => $this->answered_by_pic_id,
            'decided_at' => $this->answered_at,
        ]);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['prd_version_id', 'commentable_type', 'commentable_id', 'target_lineage_key', 'parent_id', 'author_type', 'author_id', 'body', 'resolved_at', 'resolved_by'])]
class Comment extends Model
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
            'resolved_at' => 'datetime',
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
     * @return MorphTo<Model, $this>
     */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Comment, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id')->oldest();
    }

    /**
     * Human label of the PRD part this comment is about.
     */
    public function targetLabel(): string
    {
        $target = $this->commentable;

        return match (true) {
            $target instanceof PrdFeature => "Fitur: {$target->title}",
            $target instanceof PrdVariable => "Variabel: {$target->name}",
            $target instanceof PrdValue => 'Nilai: '.($target->ac_code ? "{$target->ac_code} · " : '').$target->value_label,
            $target instanceof PrdScopeItem => 'Out of scope: '.str($target->text)->limit(60),
            $target instanceof PrdNfr => "NFR: {$target->category}",
            default => 'PRD (umum)',
        };
    }
}

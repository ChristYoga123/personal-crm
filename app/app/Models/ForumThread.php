<?php

namespace App\Models;

use App\Enums\ForumProcessedAction;
use App\Enums\ForumThreadLabel;
use App\Enums\ForumThreadStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

#[Fillable(['project_id', 'title', 'label', 'status', 'processed_action', 'processed_reason', 'done_criteria', 'cr_amount', 'linked_type', 'linked_id', 'author_type', 'author_id'])]
class ForumThread extends Model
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
            'label' => ForumThreadLabel::class,
            'status' => ForumThreadStatus::class,
            'processed_action' => ForumProcessedAction::class,
            'done_criteria' => 'array',
            'cr_amount' => 'integer',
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
     * @return MorphTo<Model, $this>
     */
    public function linked(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<ForumPost, $this>
     */
    public function forumPosts(): HasMany
    {
        return $this->hasMany(ForumPost::class, 'forum_thread_id');
    }

    /**
     * Open a thread with its first post.
     */
    public static function start(Project $project, User $author, string $title, ForumThreadLabel $label, string $body): self
    {
        return DB::transaction(function () use ($project, $author, $title, $label, $body): self {
            $thread = $project->forumThreads()->create([
                'title' => $title,
                'label' => $label,
                'status' => ForumThreadStatus::Terbuka,
                'author_type' => $author->getMorphClass(),
                'author_id' => $author->getKey(),
            ]);

            $thread->reply($author, $body);

            return $thread;
        });
    }

    public function reply(User $author, string $body): ForumPost
    {
        $post = $this->forumPosts()->create([
            'author_type' => $author->getMorphClass(),
            'author_id' => $author->getKey(),
            'body' => $body,
        ]);

        $this->touch();

        return $post;
    }

    /**
     * Admin decides what a "kebutuhan" thread becomes (AC-M08-10).
     */
    /**
     * @param  list<string>  $doneCriteria  required for a bonus, so it is clear when it is done
     */
    public function process(ForumProcessedAction $action, ?string $reason, array $doneCriteria = [], ?int $crAmount = null): void
    {
        throw_if($action->requiresReason() && blank($reason), InvalidArgumentException::class, 'Alasan wajib diisi untuk keputusan ini.');

        $doneCriteria = array_values(array_filter(array_map(fn (mixed $item): string => trim((string) $item), $doneCriteria)));

        throw_if(in_array($action, [ForumProcessedAction::Bonus, ForumProcessedAction::ChangeRequest], true) && $doneCriteria === [], InvalidArgumentException::class, $action->getLabel().' wajib punya minimal satu kriteria selesai.');
        throw_if($action === ForumProcessedAction::ChangeRequest && ($crAmount ?? 0) <= 0, InvalidArgumentException::class, 'Change request wajib punya nominal.');

        $this->update([
            'status' => ForumThreadStatus::Diproses,
            'processed_action' => $action,
            'processed_reason' => $reason,
            'done_criteria' => in_array($action, [ForumProcessedAction::Bonus, ForumProcessedAction::ChangeRequest], true) ? $doneCriteria : null,
            'cr_amount' => $action === ForumProcessedAction::ChangeRequest ? $crAmount : null,
        ]);
    }
}

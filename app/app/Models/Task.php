<?php

namespace App\Models;

use App\Enums\DescriptionSource;
use App\Enums\TaskPriority;
use App\Enums\TaskType;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

#[Fillable(['project_id', 'board_column_id', 'rank', 'title', 'type', 'priority', 'due_date', 'description', 'description_source', 'ticket_id', 'ac_lineage_key', 'feature_lineage_key', 'is_unscheduled', 'completed_at', 'assignee_id'])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, HasUlids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'description_source' => DescriptionSource::class,
            'type' => TaskType::class,
            'priority' => TaskPriority::class,
            'due_date' => 'date',
            'is_unscheduled' => 'boolean',
            'completed_at' => 'datetime',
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
     * @return BelongsTo<BoardColumn, $this>
     */
    public function boardColumn(): BelongsTo
    {
        return $this->belongsTo(BoardColumn::class, 'board_column_id');
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return HasMany<TaskEvent, $this>
     */
    public function taskEvents(): HasMany
    {
        return $this->hasMany(TaskEvent::class, 'task_id');
    }

    protected static function booted(): void
    {
        static::updating(function (Task $task): void {
            if ($task->isDirty('description') && $task->description_source === DescriptionSource::Copied) {
                $task->description_source = DescriptionSource::Edited;
            }
        });
    }

    /**
     * @return HasMany<TaskChecklistItem, $this>
     */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(TaskChecklistItem::class)->orderBy('position');
    }

    /**
     * Move the task to a column at a zero-based index. Ranks of the target column are rewritten as
     * evenly spaced, zero-padded strings, so ordering stays unique and deterministic (AC-M13-04/05).
     */
    public function moveTo(BoardColumn $column, int $index, ?User $user = null): void
    {
        throw_unless($column->project_id === $this->project_id, InvalidArgumentException::class, 'Kolom bukan milik proyek task ini.');

        DB::transaction(function () use ($column, $index, $user): void {
            $from = $this->board_column_id;

            $siblings = $column->tasks()->whereKeyNot($this->getKey())->orderBy('rank')->orderBy('id')->get()->values();
            $index = max(0, min($index, $siblings->count()));
            $siblings->splice($index, 0, [$this]);

            $this->board_column_id = $column->getKey();
            $this->completed_at = $column->is_done_column ? ($this->completed_at ?? now()) : null;

            foreach ($siblings as $position => $task) {
                $task->rank = self::rankFor($position);
                $task->save();
            }

            if ($from !== $column->getKey() || $user !== null) {
                $this->taskEvents()->create([
                    'action' => $from === $column->getKey() ? 'reordered' : 'moved',
                    'from_column_id' => $from,
                    'to_column_id' => $column->getKey(),
                    'user_id' => $user?->getKey(),
                    'occurred_at' => now(),
                ]);
            }
        });
    }

    public static function rankFor(int $position): string
    {
        return str_pad((string) (($position + 1) * 1000), 10, '0', STR_PAD_LEFT);
    }

    /**
     * Rank that puts a new task at the bottom of a column.
     */
    public static function bottomRankOf(BoardColumn $column): string
    {
        return self::rankFor($column->tasks()->count());
    }

    /**
     * @return array{done: int, total: int}
     */
    public function checklistProgress(): array
    {
        $items = $this->relationLoaded('checklistItems') ? $this->checklistItems : $this->checklistItems()->get();

        return ['done' => $items->where('is_done', true)->count(), 'total' => $items->count()];
    }
}

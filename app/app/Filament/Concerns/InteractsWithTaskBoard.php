<?php

namespace App\Filament\Concerns;

use App\Support\AiPrompt;
use App\Filament\Actions\CopyPromptAction;
use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Kanban board shared by the project tab and the cross-project board (M13).
 * Both read and write the same task rows, so there is never a second copy (AC-M13-10).
 */
trait InteractsWithTaskBoard
{
    /**
     * Limit the tasks on this board, e.g. to one project.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    abstract protected function scopeBoardTasks(Builder $query): Builder;

    abstract public function showsProjectOnCards(): bool;

    /**
     * Columns are the standard four, matched across projects by position.
     *
     * @return list<array{position: int, name: string, is_done: bool, tasks: Collection<int, Task>}>
     */
    public function getBoard(): array
    {
        $tasks = $this->scopeBoardTasks(Task::query())
            ->join('board_columns', 'board_columns.id', '=', 'tasks.board_column_id')
            ->select('tasks.*', 'board_columns.position as column_position')
            ->with(['project.client', 'assignee', 'checklistItems'])
            ->orderBy('tasks.rank')
            ->orderBy('tasks.id')
            ->get()
            ->groupBy('column_position');

        return collect(Project::DefaultBoardColumns)
            ->map(fn (array $column, int $position): array => [
                'position' => $position,
                'name' => $column['name'],
                'is_done' => $column['is_done_column'],
                'tasks' => $tasks->get($position, collect()),
            ])
            ->values()
            ->all();
    }

    /**
     * Called by SortableJS after a drop. The index is within the visible column; on the
     * cross-project board it is translated to an index among the task's own project.
     */
    public function moveTask(string $taskId, int $position, int $index): void
    {
        $task = $this->scopeBoardTasks(Task::query())->findOrFail($taskId);
        $column = $task->project->ensureBoardColumns()->firstWhere('position', $position);

        abort_if($column === null, 404);

        $visibleBefore = collect($this->getBoard()[$position]['tasks'] ?? [])
            ->reject(fn (Task $other): bool => $other->is($task))
            ->take($index);

        $task->moveTo($column, $visibleBefore->where('project_id', $task->project_id)->count(), $this->currentUser());
    }

    public function editTaskAction(): EditAction
    {
        return EditAction::make('editTask')
            ->record(fn (array $arguments): Task => $this->scopeBoardTasks(Task::query())->findOrFail($arguments['task'] ?? null))
            ->slideOver()
            ->modalWidth('2xl')
            ->modalHeading(fn (Task $record): string => $record->title)
            ->modalDescription(fn (Task $record): string => $record->project->name.' · '.$record->project->client?->name)
            ->schema($this->taskFormSchema())
            ->extraModalFooterActions([
                CopyPromptAction::make('copyTaskPrompt', fn (array $mountedActions): array => [
                    ['title' => $mountedActions[0]->getRecord()->title, 'prompt' => AiPrompt::forTask($mountedActions[0]->getRecord())],
                ]),
                Action::make('deleteTask')
                    ->label('Hapus')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(function (array $mountedActions): void {
                        $mountedActions[0]->getRecord()?->delete();

                        Notification::make()->title('Task dihapus')->success()->send();
                    })
                    ->cancelParentActions(),
            ]);
    }

    /**
     * @return array<int, mixed>
     */
    protected function taskFormSchema(bool $withChecklist = true): array
    {
        return array_values(array_filter([
            TextInput::make('title')->label('Judul')->required()->maxLength(255),
            Grid::make(4)->schema([
                Select::make('type')->label('Tipe')->options(TaskType::class)->required()->default(TaskType::Fitur),
                Select::make('priority')->label('Prioritas')->options(TaskPriority::class)->required()->default(TaskPriority::Sedang),
                Select::make('assignee_id')
                    ->label('Dikerjakan oleh')
                    ->options(fn (): array => User::query()->whereDoesntHave('roles', fn (Builder $query): Builder => $query->where('name', Role::Client->value))->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                DatePicker::make('due_date')->label('Tenggat'),
            ]),
            Textarea::make('description')->label('Deskripsi')->rows(4),
            ! $withChecklist ? Repeater::make('new_checklist')
                ->label('Checklist')
                ->simple(TextInput::make('label')->required())
                ->addActionLabel('Tambah item')
                ->defaultItems(0) : null,
            ! $withChecklist ? null : Repeater::make('checklist')
                ->label('Checklist')
                ->relationship('checklistItems')
                ->orderColumn('position')
                ->table([
                    Repeater\TableColumn::make('Selesai')->width('80px'),
                    Repeater\TableColumn::make('Item'),
                ])
                ->schema([
                    Checkbox::make('is_done')->hiddenLabel(),
                    TextInput::make('label')->hiddenLabel()->required(),
                ])
                ->addActionLabel('Tambah item')
                ->defaultItems(0),
        ]));
    }

    protected function currentUser(): User
    {
        /** @var User */
        return auth()->user();
    }

    /**
     * Create a task at the bottom of the project's backlog, with optional checklist items.
     *
     * @param  array<string, mixed>  $data
     */
    protected function createTaskInBacklog(Project $project, array $data): Task
    {
        $backlog = $project->ensureBoardColumns()->first();
        $items = collect($data['new_checklist'] ?? [])->map(fn (mixed $item): ?string => is_array($item) ? ($item['label'] ?? null) : $item)->filter()->values()->all();
        unset($data['new_checklist'], $data['project_id']);

        $task = $project->tasks()->create([...$data, 'board_column_id' => $backlog->getKey(), 'rank' => Task::bottomRankOf($backlog)]);

        foreach ($items as $position => $label) {
            $task->checklistItems()->create(['label' => $label, 'position' => $position + 1]);
        }

        return $task;
    }
}

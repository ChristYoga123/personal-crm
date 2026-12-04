<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Concerns\InteractsWithTaskBoard;
use App\Models\Project;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Every project's tasks on one board; each card shows project and client (AC-M13-11).
 */
class TaskBoard extends Page
{
    use InteractsWithTaskBoard;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static ?string $navigationLabel = 'Papan tugas';

    protected static ?string $title = 'Papan tugas';

    protected static ?string $slug = 'work/board';

    protected string $view = 'filament.admin.pages.task-board';

    protected Width|string|null $maxContentWidth = 'full';

    /**
     * Kept in the URL so a shared link opens with the same filter (AC-M13-12).
     */
    #[Url(as: 'proyek')]
    public ?string $projectFilter = null;

    protected function scopeBoardTasks(Builder $query): Builder
    {
        return $query->when($this->projectFilter, fn (Builder $query, string $projectId): Builder => $query->where('tasks.project_id', $projectId));
    }

    public function showsProjectOnCards(): bool
    {
        return true;
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('filterProject')
                ->label(fn (): string => $this->projectFilter ? 'Proyek: '.Project::query()->find($this->projectFilter)?->name : 'Semua proyek')
                ->icon(Heroicon::OutlinedFunnel)
                ->color('gray')
                ->fillForm(fn (): array => ['project_id' => $this->projectFilter])
                ->schema([
                    Select::make('project_id')
                        ->label('Proyek')
                        ->placeholder('Semua proyek')
                        ->options(fn (): array => Project::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable(),
                ])
                ->action(fn (array $data) => $this->projectFilter = $data['project_id'] ?? null),
            Action::make('createTask')
                ->label('Task baru')
                ->icon(Heroicon::OutlinedPlus)
                ->slideOver()
                ->modalWidth('2xl')
                ->fillForm(fn (): array => ['project_id' => $this->projectFilter])
                ->schema(fn (): array => [
                    Select::make('project_id')
                        ->label('Proyek')
                        ->options(fn (): array => Project::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->required(),
                    ...$this->taskFormSchema(withChecklist: false),
                ])
                ->action(function (array $data): void {
                    $this->createTaskInBacklog(Project::query()->findOrFail($data['project_id']), $data);

                    Notification::make()->title('Task dibuat di Backlog')->success()->send();
                }),
        ];
    }
}

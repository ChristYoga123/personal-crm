<?php

namespace App\Filament\Admin\Resources\Projects\Pages;

use App\Filament\Admin\Resources\Projects\ProjectResource;
use App\Filament\Concerns\InteractsWithTaskBoard;
use App\Models\Project;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * @property Project $record
 */
class ProjectBoard extends Page
{
    use \App\Filament\Concerns\KeepsSubNavigationOrder;

    use InteractsWithRecord;
    use InteractsWithTaskBoard;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'Tugas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected string $view = 'filament.admin.pages.task-board';

    protected Width|string|null $maxContentWidth = 'full';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::getResource()::canEdit($this->record), 403);

        $this->record->ensureBoardColumns();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Tugas · '.$this->record->name;
    }

    protected function scopeBoardTasks(Builder $query): Builder
    {
        return $query->where('tasks.project_id', $this->record->getKey());
    }

    public function showsProjectOnCards(): bool
    {
        return false;
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateFromPrd')
                ->label('Buat task dari PRD')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->disabled(fn (): bool => $this->record->latestSealedPrdVersion() === null)
                ->tooltip(fn (): ?string => $this->record->latestSealedPrdVersion() === null ? 'PRD belum tersegel.' : null)
                ->requiresConfirmation()
                ->modalDescription('Satu task per fitur dari PRD tersegel terbaru, dengan AC sebagai checklist. Fitur/AC yang sudah ada di papan tidak dibuat ulang.')
                ->action(function (): void {
                    $result = $this->record->generateTasksFromPrd();

                    Notification::make()
                        ->title("{$result['tasks']} task baru, {$result['items']} item checklist ditambahkan")
                        ->success()
                        ->send();
                }),
            Action::make('createTask')
                ->label('Task baru')
                ->icon(Heroicon::OutlinedPlus)
                ->slideOver()
                ->modalWidth('2xl')
                ->schema(fn (): array => $this->taskFormSchema(withChecklist: false))
                ->action(function (array $data): void {
                    $this->createTaskInBacklog($this->record, $data);

                    Notification::make()->title('Task dibuat di Backlog')->success()->send();
                }),
        ];
    }
}

<?php

namespace App\Filament\Admin\Resources\Projects\Pages;

use App\Filament\Admin\Resources\Projects\ProjectResource;
use App\Models\ForumThread;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditProject extends EditRecord
{
    use \App\Filament\Concerns\KeepsSubNavigationOrder;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'Ringkasan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInformationCircle;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('startFollowUp')
                ->label('Buat proyek lanjutan')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->modalHeading('Buat proyek lanjutan')
                ->modalDescription('Untuk fase berikutnya atau change request besar. Proyek baru punya PRD, termin, dan tagihan sendiri; klien dan PIC ikut disalin.')
                ->modalSubmitActionLabel('Buat proyek')
                ->fillForm(fn (Project $record): array => [
                    'name' => $record->name.' – Fase '.($record->followUpProjects()->count() + 2),
                    'code' => $record->code.'-F'.($record->followUpProjects()->count() + 2),
                    'deferred_request_ids' => $record->deferredRequests()->pluck('id')->all(),
                ])
                ->schema(fn (Project $record): array => [
                    TextInput::make('name')
                        ->label('Nama proyek')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('code')
                        ->label('Kode')
                        ->required()
                        ->maxLength(32)
                        ->unique(Project::class, 'code'),
                    CheckboxList::make('deferred_request_ids')
                        ->label('Bawa permintaan "fase berikutnya"')
                        ->helperText('Masuk ke brief proyek baru sebagai kandidat fitur, siap diimpor ke PRD.')
                        ->options($record->deferredRequests()->orderBy('created_at')->pluck('title', 'id')->all())
                        ->descriptions($record->deferredRequests()->get()->mapWithKeys(fn (ForumThread $thread): array => [$thread->getKey() => (string) $thread->processed_reason])->filter()->all())
                        ->bulkToggleable()
                        ->visible($record->deferredRequests()->exists()),
                ])
                ->action(function (Project $record, array $data): void {
                    /** @var User $admin */
                    $admin = Filament::auth()->user();

                    $followUp = $record->startFollowUp($admin, $data['name'], $data['code'], array_values($data['deferred_request_ids'] ?? []));

                    Notification::make()->title("Proyek {$followUp->name} dibuat")->body('Lengkapi nilai kontrak dan termin, lalu susun PRD-nya.')->success()->send();

                    $this->redirect(ProjectResource::getUrl('edit', ['record' => $followUp]));
                }),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}

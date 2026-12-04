<?php

namespace App\Filament\Client\Resources\Projects\Pages;

use App\Enums\ContractVersionStatus;
use App\Filament\Client\Resources\Projects\ProjectResource;
use App\Models\ContractVersion;
use App\Models\Pic;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

/**
 * The PIC reads the contract once it is sent, and approves it or asks for changes (M10, M19).
 *
 * @property Project $record
 */
class ProjectContract extends Page
{
    use \App\Filament\Concerns\KeepsSubNavigationOrder;

    use InteractsWithRecord;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'Kontrak';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected string $view = 'filament.pages.project-contract';

    public ?string $versionId = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->versionId = $this->record->contract()?->contractVersions()
            ->whereIn('status', [ContractVersionStatus::Review, ContractVersionStatus::Tersegel])
            ->orderByDesc('version')
            ->value('id');
    }

    public function getTitle(): string|Htmlable
    {
        return 'Kontrak · '.$this->record->name;
    }

    public function getVersion(): ?ContractVersion
    {
        return $this->versionId ? ContractVersion::query()->find($this->versionId) : null;
    }

    public function isTeam(): bool
    {
        return false;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approveContract')
                ->label('Setujui kontrak')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->visible(fn (): bool => $this->getVersion()?->status === ContractVersionStatus::Review && $this->getVersion()->picApproval() === null)
                ->modalHeading('Setujui kontrak')
                ->modalDescription('Persetujuan ini mengikat isi kontrak yang Anda lihat sekarang. Bila isinya berubah, persetujuan tidak berlaku.')
                ->modalSubmitActionLabel('Setujui')
                ->fillForm(fn (): array => ['expected_content_sha256' => $this->getVersion()?->content_sha256])
                ->schema([
                    Hidden::make('expected_content_sha256'),
                    TextEntry::make('consent')->hiddenLabel()->state(ContractVersion::ConsentText),
                    Checkbox::make('accepted')
                        ->label('Saya sudah membaca dan menyetujui pernyataan di atas.')
                        ->accepted()
                        ->validationMessages(['accepted' => 'Centang pernyataan untuk menyetujui.']),
                    TextEntry::make('hash')
                        ->label('Sidik isi (SHA-256)')
                        ->state(fn (): ?string => $this->getVersion()?->content_sha256)
                        ->fontFamily('mono')
                        ->size('xs')
                        ->copyable(),
                ])
                ->action(function (array $data, Action $action): void {
                    try {
                        $this->getVersion()->approveByPic($this->currentPic(), $this->currentUser(), (string) $data['expected_content_sha256'], (string) request()->ip(), (string) request()->userAgent());
                    } catch (ValidationException $exception) {
                        Notification::make()->title(collect($exception->errors())->flatten()->first())->danger()->send();
                        $action->halt();
                    }

                    Notification::make()->title('Kontrak disetujui')->body('Tim akan menyetujui dan menyegel kontrak ini.')->success()->send();
                }),
            Action::make('requestRevision')
                ->label('Minta perubahan')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('gray')
                ->visible(fn (): bool => $this->getVersion()?->status === ContractVersionStatus::Review)
                ->modalDescription('Kontrak kembali ke tim untuk diperbaiki, lalu dikirim ulang. Persetujuan yang sudah diberikan ikut batal.')
                ->schema([Textarea::make('reason')->label('Apa yang perlu diubah?')->rows(4)->required()])
                ->action(function (array $data): void {
                    $this->getVersion()->returnToDraft($data['reason']);
                    $this->versionId = $this->record->contract()?->contractVersions()->where('status', ContractVersionStatus::Tersegel)->orderByDesc('version')->value('id');

                    Notification::make()->title('Permintaan perubahan terkirim')->success()->send();
                }),
            Action::make('print')
                ->label('Cetak')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn (): bool => $this->getVersion() !== null)
                ->url(fn (): string => route('documents.contract', $this->getVersion()), shouldOpenInNewTab: true),
        ];
    }

    protected function currentUser(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }

    protected function currentPic(): Pic
    {
        return $this->record->picFor($this->currentUser()) ?? abort(403);
    }
}

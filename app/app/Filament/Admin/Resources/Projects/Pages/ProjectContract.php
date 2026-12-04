<?php

namespace App\Filament\Admin\Resources\Projects\Pages;

use App\Enums\ContractVersionStatus;
use App\Filament\Admin\Resources\Projects\ProjectResource;
use App\Models\ContractVersion;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

/**
 * The project's contract (M10): drafted from the clause library, sent to the client, approved by both, sealed.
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

        abort_unless(static::getResource()::canEdit($this->record), 403);

        $this->versionId = $this->record->contract()?->latestVersion()?->getKey();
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
        return true;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('startContract')
                ->label('Buat draf kontrak')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => $this->getVersion() === null)
                ->disabled(fn (): bool => $this->record->latestSealedPrdVersion() === null)
                ->tooltip(fn (): ?string => $this->record->latestSealedPrdVersion() === null ? 'PRD harus disegel dulu' : null)
                ->action(function (): void {
                    $this->versionId = ContractVersion::startFor($this->record)->getKey();

                    Notification::make()->title('Draf kontrak dibuat dari pustaka pasal')->body('Lengkapi data para pihak, lalu kirim ke klien.')->success()->send();
                }),
            Action::make('editParties')
                ->label('Data klien')
                ->icon(Heroicon::OutlinedUserGroup)
                ->color('gray')
                ->visible(fn (): bool => (bool) $this->getVersion()?->isEditable())
                ->modalDescription('Data penyedia (nama usaha, penanda tangan, alamat) dan denda diambil dari Pengaturan.')
                ->fillForm(fn (): array => $this->getVersion()->draft_data ?? [])
                ->schema([
                    TextInput::make('client_name')->label('Nama resmi klien (perorangan / PT / CV)')->required()->maxLength(255),
                    Grid::make(2)->schema([
                        TextInput::make('client_representative')->label('Penanda tangan')->required()->maxLength(255),
                        TextInput::make('client_title')->label('Jabatan')->placeholder('Direktur')->required()->maxLength(255),
                    ]),
                    Textarea::make('client_address')->label('Alamat klien')->rows(2)->required(),
                    TextInput::make('city')->label('Kota forum sengketa')->placeholder('Jember')->required()->maxLength(255),
                ])
                ->action(function (array $data): void {
                    $this->getVersion()->updateDraft($data);

                    Notification::make()->title('Data klien disimpan')->success()->send();
                }),
            Action::make('sendToClient')
                ->label('Kirim ke klien')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (): bool => (bool) $this->getVersion()?->isEditable())
                ->requiresConfirmation()
                ->modalHeading('Kirim kontrak ke klien?')
                ->modalDescription('Isi kontrak dibekukan dan diberi hash. Klien menyetujui di portal, lalu Anda menyegel.')
                ->action(function (Action $action): void {
                    try {
                        $this->getVersion()->send();
                    } catch (ValidationException $exception) {
                        Notification::make()->title('Belum bisa dikirim')->body(collect($exception->errors())->flatten()->join(' '))->danger()->send();
                        $action->halt();
                    }

                    Notification::make()->title('Kontrak dikirim ke klien')->success()->send();
                }),
            Action::make('pullBack')
                ->label('Tarik ke draf')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn (): bool => $this->getVersion()?->status === ContractVersionStatus::Review)
                ->schema([Textarea::make('reason')->label('Alasan')->rows(2)->required()])
                ->action(function (array $data): void {
                    $this->getVersion()->returnToDraft($data['reason']);

                    Notification::make()->title('Kontrak kembali ke draf')->success()->send();
                }),
            Action::make('approveAndSeal')
                ->label('Setujui & segel')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('success')
                ->visible(fn (): bool => $this->getVersion()?->status === ContractVersionStatus::Review)
                ->disabled(fn (): bool => $this->getVersion()?->picApproval() === null)
                ->tooltip(fn (): ?string => $this->getVersion()?->picApproval() === null ? 'Menunggu persetujuan PIC klien' : null)
                ->requiresConfirmation()
                ->modalHeading('Setujui dan segel kontrak?')
                ->modalDescription(fn (): string => 'Disetujui PIC: '.($this->getVersion()?->picApproval()?->pic?->name ?? '—').'. Setelah disegel, isi tidak bisa diubah; perubahan lewat amandemen. Hash: '.$this->getVersion()?->content_sha256)
                ->action(function (Action $action): void {
                    $version = $this->getVersion();

                    try {
                        $version->approveByAdmin($this->currentUser(), (string) $version->content_sha256, (string) request()->ip(), (string) request()->userAgent());
                    } catch (ValidationException $exception) {
                        Notification::make()->title(collect($exception->errors())->flatten()->first())->danger()->send();
                        $action->halt();
                    }

                    Notification::make()->title('Kontrak tersegel')->success()->send();
                }),
            Action::make('amend')
                ->label('Buat amandemen')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => $this->getVersion()?->status === ContractVersionStatus::Tersegel)
                ->requiresConfirmation()
                ->modalDescription('Kontrak tersegel tetap utuh. Draf amandemen dibuat dari isinya dan harus disetujui ulang kedua pihak. Untuk tambahan fitur biasa, cukup lewat Permintaan → Change request.')
                ->action(function (): void {
                    $this->versionId = $this->getVersion()->amend()->getKey();

                    Notification::make()->title('Draf amandemen dibuat')->success()->send();
                }),
            Action::make('print')
                ->label('Cetak')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn (): bool => $this->getVersion() !== null)
                ->url(fn (): string => route('documents.contract', $this->getVersion()), shouldOpenInNewTab: true),
        ];
    }

    public function toggleClauseAction(): Action
    {
        return Action::make('toggleClause')
            ->label(fn (array $arguments): string => ($arguments['used'] ?? true) ? 'Tidak dipakai' : 'Pakai lagi')
            ->link()
            ->size('xs')
            ->color(fn (array $arguments): string => ($arguments['used'] ?? true) ? 'danger' : 'primary')
            ->schema(fn (array $arguments): array => ($arguments['used'] ?? true) && ($arguments['required'] ?? false) ? [
                Textarea::make('reason')->label('Alasan menghapus pasal wajib')->rows(2)->required(),
            ] : [])
            ->modalHeading(fn (array $arguments): ?string => ($arguments['used'] ?? true) && ($arguments['required'] ?? false) ? 'Hapus pasal wajib?' : null)
            ->action(function (array $arguments, array $data): void {
                $version = $this->getVersion();
                $clause = $version->contractClauses()->findOrFail($arguments['id']);

                $version->setClauseUsed($clause, ! ($arguments['used'] ?? true), $data['reason'] ?? null);
            });
    }

    protected function currentUser(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}

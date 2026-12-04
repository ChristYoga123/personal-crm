<?php

namespace App\Filament\Client\Resources\Projects\Pages;

use App\Filament\Client\Resources\Projects\ProjectResource;
use App\Filament\Concerns\ListsAcceptanceSubmissions;
use App\Models\AcceptanceSubmission;
use App\Models\Pic;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * The PIC tests delivered features and accepts or rejects them per AC (M15).
 *
 * @property Project $record
 */
class ProjectAcceptance extends Page implements HasTable
{
    use \App\Filament\Concerns\KeepsSubNavigationOrder;

    use InteractsWithRecord;
    use InteractsWithTable;
    use ListsAcceptanceSubmissions;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'Penerimaan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Penerimaan · '.$this->record->name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $this->acceptanceTable($table, recordActions: [
            Action::make('openBast')
                ->label('BAST')
                ->icon(Heroicon::OutlinedDocumentCheck)
                ->color('success')
                ->visible(fn (AcceptanceSubmission $record): bool => $record->bast() !== null)
                ->url(fn (AcceptanceSubmission $record): ?string => ($bast = $record->bast()) ? route('documents.bast', $bast) : null, shouldOpenInNewTab: true),
            Action::make('acceptSubmission')
                ->label('Terima')
                ->icon(Heroicon::OutlinedCheck)
                ->color('success')
                ->visible(fn (AcceptanceSubmission $record): bool => $record->isAwaitingResponse())
                ->requiresConfirmation()
                ->modalHeading('Terima milestone ini?')
                ->modalDescription('Anda menyatakan semua AC dalam pengajuan ini sudah sesuai. Setelah diterima, BAST akan diterbitkan.')
                ->action(function (AcceptanceSubmission $record): void {
                    $record->accept($this->currentPic());

                    Notification::make()->title('Milestone diterima')->success()->send();
                }),
            Action::make('noteExtra')
                ->label('Catatan tambahan')
                ->icon(Heroicon::OutlinedGift)
                ->color('gray')
                ->visible(fn (AcceptanceSubmission $record): bool => $record->isAwaitingResponse() && $record->acceptanceExtras()->where('kind', 'bonus')->exists())
                ->modalHeading('Catatan untuk tambahan (bonus)')
                ->modalDescription('Tambahan ini dikerjakan tanpa biaya dan tidak mengubah kontrak. Catatan Anda tidak menahan penerimaan milestone.')
                ->schema(fn (AcceptanceSubmission $record): array => [
                    Select::make('extra_id')
                        ->label('Tambahan')
                        ->options($record->acceptanceExtras()->where('kind', 'bonus')->with('forumThread')->get()->mapWithKeys(fn ($extra): array => [$extra->getKey() => $extra->forumThread->title])->all())
                        ->required(),
                    Textarea::make('note')->label('Catatan')->rows(3)->required(),
                ])
                ->action(function (AcceptanceSubmission $record, array $data): void {
                    $record->noteExtra($data['extra_id'], $data['note']);

                    Notification::make()->title('Catatan terkirim')->success()->send();
                }),
            Action::make('rejectSubmission')
                ->label('Ada yang belum sesuai')
                ->icon(Heroicon::OutlinedXMark)
                ->color('danger')
                ->visible(fn (AcceptanceSubmission $record): bool => $record->isAwaitingResponse() && $record->hasAcceptanceCriteria())
                ->slideOver()
                ->modalHeading('AC mana yang belum sesuai?')
                ->modalDescription(new HtmlString('Pilih AC yang tidak berjalan seperti tertulis, beserta apa yang terjadi. Kalau yang Anda inginkan hal baru di luar AC, ajukan lewat menu <strong>Permintaan</strong>, bukan di sini.'))
                ->modalSubmitActionLabel('Kirim')
                ->schema(fn (AcceptanceSubmission $record): array => [
                    Repeater::make('rejections')
                        ->hiddenLabel()
                        ->minItems(1)
                        ->defaultItems(1)
                        ->addActionLabel('Tambah AC lain')
                        ->schema([
                            Select::make('ac_lineage_key')
                                ->label('AC')
                                ->options($record->acceptanceCriteria()->mapWithKeys(fn ($value): array => [$value->lineage_key => "{$value->ac_code} · {$value->prdVariable->name} = {$value->value_label}"])->all())
                                ->required(),
                            Textarea::make('reason')
                                ->label('Apa yang terjadi?')
                                ->placeholder('Contoh: file 12 MB tetap tersimpan, tidak muncul pesan "maks 10 MB".')
                                ->rows(3)
                                ->required(),
                        ]),
                ])
                ->action(function (AcceptanceSubmission $record, array $data): void {
                    $record->reject($this->currentPic(), array_values($data['rejections'] ?? []));

                    Notification::make()->title('Terima kasih, tim akan memperbaiki')->success()->send();
                }),
        ]);
    }

    protected function currentPic(): Pic
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $this->record->picFor($user) ?? abort(403);
    }
}

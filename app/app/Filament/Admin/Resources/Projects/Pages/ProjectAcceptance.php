<?php

namespace App\Filament\Admin\Resources\Projects\Pages;

use App\Enums\AcceptanceStatus;
use App\Enums\PaymentTermType;
use App\Filament\Admin\Resources\Projects\ProjectResource;
use App\Filament\Concerns\ListsAcceptanceSubmissions;
use App\Models\AcceptanceSubmission;
use App\Models\Bast;
use App\Models\MilestoneFeature;
use App\Models\PrdValue;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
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
use Illuminate\Database\Eloquent\Builder;

/**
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

        abort_unless(static::getResource()::canEdit($this->record), 403);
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
        return $this->acceptanceTable(
            $table,
            recordActions: [
                Action::make('openBast')
                    ->label('BAST')
                    ->icon(Heroicon::OutlinedDocumentCheck)
                    ->color('success')
                    ->visible(fn (AcceptanceSubmission $record): bool => $record->bast() !== null)
                    ->url(fn (AcceptanceSubmission $record): ?string => ($bast = $record->bast()) ? route('documents.bast', $bast) : null, shouldOpenInNewTab: true),
                Action::make('issueBast')
                    ->label('Terbitkan BAST')
                    ->icon(Heroicon::OutlinedDocumentCheck)
                    ->color('warning')
                    ->visible(fn (AcceptanceSubmission $record): bool => $record->status === AcceptanceStatus::DeemedAccepted && $record->bast() === null)
                    ->requiresConfirmation()
                    ->modalHeading('Terbitkan BAST atas dasar "dianggap diterima"?')
                    ->modalDescription(fn (): string => $this->record->hasSealedContract()
                        ? 'Klien tidak menanggapi sampai batas waktu.'
                        : 'Belum ada kontrak tersegel yang memuat klausul penerimaan diam-diam. BAST akan ditandai "tanpa dasar kontraktual". Pastikan klien sudah diberi tahu.')
                    ->action(function (AcceptanceSubmission $record): void {
                        $bast = Bast::issueFor($record);

                        Notification::make()->title("BAST {$bast->number} terbit")->success()->send();
                    }),
                Action::make('resubmit')
                    ->label('Ajukan ulang')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->visible(fn (AcceptanceSubmission $record): bool => $record->status === AcceptanceStatus::Ditolak && $record->isLatestRound())
                    ->slideOver()
                    ->modalWidth('2xl')
                    ->modalHeading(fn (AcceptanceSubmission $record): string => 'Ajukan ulang · '.$record->milestone->name)
                    ->modalDescription(fn (AcceptanceSubmission $record): string => 'Putaran '.($record->roundNumber() + 1).'. Fitur sama, batas waktu dihitung ulang. Pengajuan yang ditolak tetap tersimpan sebagai riwayat.')
                    ->modalSubmitActionLabel('Kirim ulang ke klien')
                    ->fillForm(fn (AcceptanceSubmission $record): array => [
                        'staging_url' => $record->staging_url,
                        'access_notes' => $record->access_notes,
                    ])
                    ->schema(fn (AcceptanceSubmission $record): array => [
                        Textarea::make('fix_notes')
                            ->label('Apa yang sudah diperbaiki?')
                            ->helperText('Klien yang menolak: '.$record->acceptanceRejections->map(fn ($rejection): string => $rejection->reason)->join(' · '))
                            ->rows(4)
                            ->required(),
                        TextInput::make('staging_url')->label('Link untuk dicoba')->url()->required(),
                        Textarea::make('access_notes')->label('Catatan akses & cara uji')->rows(3),
                    ])
                    ->action(function (AcceptanceSubmission $record, array $data): void {
                        /** @var User $admin */
                        $admin = auth()->user();

                        $record->resubmit($admin, $data);

                        Notification::make()->title('Diajukan ulang ke klien')->success()->send();
                    }),
                Action::make('cancelSubmission')
                    ->label('Batalkan')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (AcceptanceSubmission $record): bool => $record->isAwaitingResponse())
                    ->requiresConfirmation()
                    ->action(function (AcceptanceSubmission $record): void {
                        $record->cancel();

                        Notification::make()->title('Pengajuan dibatalkan')->success()->send();
                    }),
            ],
            headerActions: [$this->submitAction()],
        );
    }

    protected function submitAction(): Action
    {
        return Action::make('submitAcceptance')
            ->label('Ajukan penerimaan')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->disabled(fn (): bool => $this->record->latestSealedPrdVersion() === null)
            ->tooltip(fn (): ?string => $this->record->latestSealedPrdVersion() === null ? 'PRD belum tersegel.' : null)
            ->slideOver()
            ->modalWidth('3xl')
            ->modalHeading('Ajukan penerimaan ke klien')
            ->modalDescription(fn (): string => 'Klien punya '.Setting::get(Setting::AcceptancePeriodDays).' hari kerja untuk menguji. Bila diam sampai batas waktu, pengajuan dianggap diterima.')
            ->modalSubmitActionLabel('Kirim ke klien')
            ->fillForm(function (): array {
                $keys = $this->finishedFeatureKeys();
                $termId = $this->record->plannedTermFor($keys);

                return [
                    'feature_lineage_keys' => $keys,
                    'payment_term_id' => $termId,
                    'name' => $termId ? $this->record->paymentTerms()->find($termId)?->label : null,
                ];
            })
            ->schema([
                TextInput::make('name')
                    ->label('Nama milestone')
                    ->placeholder('Contoh: Milestone 1 · Pembayaran')
                    ->required()
                    ->maxLength(255),
                Select::make('payment_term_id')
                    ->visible(fn ($get): bool => filled($get('feature_lineage_keys')))
                    ->label('Termin pembayaran')
                    ->helperText('Termin yang ditagih setelah milestone ini diterima.')
                    ->options(fn (): array => $this->record->paymentTerms()->where('type', '!=', PaymentTermType::Dp)->orderBy('position')->pluck('label', 'id')->all()),
                CheckboxList::make('feature_lineage_keys')
                    ->label('Fitur yang diajukan')
                    ->helperText('Tercentang otomatis: fitur yang semua AC-nya sudah dicentang di papan tugas. Boleh kosong bila hanya menyerahkan bonus.')
                    ->options(fn (): array => $this->availableFeatures())
                    ->descriptions(fn (): array => $this->featureDescriptions())
                    ->visible(fn (): bool => $this->availableFeatures() !== [])
                    ->requiredWithoutAll('extra_thread_ids,change_request_ids')
                    ->validationMessages(['required_without_all' => 'Pilih minimal satu fitur, change request, atau tambahan bonus.'])
                    ->live()
                    ->afterStateUpdated(function ($state, $set, $get): void {
                        $termId = $this->record->plannedTermFor(array_values((array) $state));

                        if ($termId === null) {
                            return;
                        }

                        $set('payment_term_id', $termId);

                        if (blank($get('name'))) {
                            $set('name', $this->record->paymentTerms()->find($termId)?->label);
                        }
                    }),
                TextEntry::make('no_features')
                    ->label('Fitur yang diajukan')
                    ->state('Semua fitur PRD tersegel sudah diajukan atau diterima. Pengajuan ini hanya untuk tambahan bonus.')
                    ->visible(fn (): bool => $this->availableFeatures() === []),
                CheckboxList::make('change_request_ids')
                    ->label('Change request yang diselesaikan')
                    ->helperText('CR yang sudah dikerjakan di milestone ini. Setelah diterima, ditagih lewat "Invoice CR".')
                    ->options(fn (): array => AcceptanceSubmission::deliverableChangeRequests($this->record)->orderBy('created_at')->pluck('title', 'id')->all())
                    ->descriptions(fn (): array => AcceptanceSubmission::deliverableChangeRequests($this->record)->get()
                        ->mapWithKeys(fn ($thread): array => [$thread->getKey() => 'Rp '.number_format((int) $thread->cr_amount, 0, ',', '.')])
                        ->all())
                    ->visible(fn (): bool => AcceptanceSubmission::deliverableChangeRequests($this->record)->exists())
                    ->live(),
                CheckboxList::make('extra_thread_ids')
                    ->label('Tambahan di luar PRD (bonus)')
                    ->helperText('Permintaan yang diputuskan "Dikerjakan tanpa biaya". Ditampilkan ke klien, tapi tidak menahan penerimaan.')
                    ->options(fn (): array => AcceptanceSubmission::deliverableBonusThreads($this->record)->orderBy('created_at')->pluck('title', 'id')->all())
                    ->live()
                    ->visible(fn (): bool => AcceptanceSubmission::deliverableBonusThreads($this->record)->exists()),
                TextInput::make('staging_url')
                    ->label('Link untuk dicoba')
                    ->url()
                    ->placeholder('https://staging.contoh.id')
                    ->required(),
                Textarea::make('access_notes')
                    ->label('Catatan akses & cara uji')
                    ->placeholder("Login: demo@contoh.id / rahasia123\nBuka menu Keuangan → Bukti Bayar, lalu coba unggah file > 10 MB.")
                    ->rows(4),
                Repeater::make('evidences')
                    ->label('Bukti per AC (opsional)')
                    ->addActionLabel('Tambah bukti')
                    ->defaultItems(0)
                    ->columns(2)
                    ->schema([
                        Select::make('ac_lineage_key')
                            ->label('AC')
                            ->options(fn ($get): array => $this->criteriaOptions((array) $get('../../feature_lineage_keys')))
                            ->required()
                            ->columnSpanFull(),
                        FileUpload::make('files')
                            ->label('Screenshot / file')
                            ->disk('local')
                            ->directory('evidence')
                            ->visibility('private')
                            ->multiple()
                            ->image()
                            ->maxSize(10240),
                        Textarea::make('note')->label('Catatan')->rows(3),
                    ]),
            ])
            ->action(function (array $data): void {
                /** @var User $admin */
                $admin = auth()->user();

                AcceptanceSubmission::submit($this->record, $admin, $data);

                Notification::make()->title('Pengajuan penerimaan dikirim ke klien')->success()->send();
            });
    }

    /**
     * Features of the latest sealed PRD that are not waiting or already accepted.
     *
     * @return array<string, string>
     */
    protected function availableFeatures(): array
    {
        $version = $this->record->latestSealedPrdVersion();

        if ($version === null) {
            return [];
        }

        $taken = MilestoneFeature::query()
            ->whereHas('milestone', fn (Builder $query): Builder => $query
                ->where('project_id', $this->record->getKey())
                ->whereHas('acceptanceSubmissions', fn (Builder $query): Builder => $query->whereIn('status', [AcceptanceStatus::Menunggu, AcceptanceStatus::Diterima, AcceptanceStatus::DeemedAccepted])))
            ->pluck('feature_lineage_key')
            ->all();

        return $version->prdFeatures()
            ->whereNotIn('lineage_key', $taken)
            ->orderBy('position')
            ->pluck('title', 'lineage_key')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected function featureDescriptions(): array
    {
        $progress = $this->record->featureProgress();
        $planned = $this->record->plannedTermsByFeature();
        $terms = $this->record->paymentTerms()->pluck('label', 'id');

        return collect($this->availableFeatures())
            ->mapWithKeys(fn (string $title, string $key): array => [$key => (isset($planned[$key]) ? 'Termin: '.$terms[$planned[$key]].' · ' : '').(isset($progress[$key])
                ? "Papan tugas: {$progress[$key]['done']}/{$progress[$key]['total']} AC dicentang"
                : 'Belum ada task di papan')])
            ->all();
    }

    /**
     * @return list<string>
     */
    protected function finishedFeatureKeys(): array
    {
        $progress = $this->record->featureProgress();

        return collect($this->availableFeatures())
            ->keys()
            ->filter(fn (string $key): bool => isset($progress[$key]) && $progress[$key]['total'] > 0 && $progress[$key]['done'] === $progress[$key]['total'])
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $featureKeys
     * @return array<string, string>
     */
    protected function criteriaOptions(array $featureKeys): array
    {
        $version = $this->record->latestSealedPrdVersion();

        if ($version === null || $featureKeys === []) {
            return [];
        }

        return PrdValue::query()
            ->whereHas('prdVariable.prdFeature', fn (Builder $query): Builder => $query->where('prd_version_id', $version->getKey())->whereIn('lineage_key', $featureKeys))
            ->whereNotNull('ac_code')
            ->with('prdVariable')
            ->get()
            ->sortBy('ac_code', SORT_NATURAL)
            ->mapWithKeys(fn ($value): array => [$value->lineage_key => "{$value->ac_code} · {$value->prdVariable->name} = {$value->value_label}"])
            ->all();
    }
}

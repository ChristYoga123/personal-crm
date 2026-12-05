<?php

namespace App\Filament\Admin\Resources\Projects\Pages;

use App\Enums\BriefItemKind;
use App\Enums\ClientQuestionStatus;
use App\Enums\PaymentTermType;
use App\Enums\PrdVersionStatus;
use App\Enums\ScopeItemType;
use App\Filament\Actions\CopyPromptAction;
use App\Filament\Admin\Resources\Projects\ProjectResource;
use App\Filament\Concerns\KeepsSubNavigationOrder;
use App\Models\BriefItem;
use App\Models\PrdFeature;
use App\Models\PrdValue;
use App\Models\PrdVariable;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Services\PrdCsv;
use App\Support\AiPrompt;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * @property-read Schema $form
 * @property Project $record
 */
class ManageProjectPrd extends Page
{
    use InteractsWithRecord;
    use KeepsSubNavigationOrder;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'PRD';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    /**
     * @var array<string, string>
     */
    private const VerificationMethods = [
        'Uji manual' => 'Uji manual',
        'Uji otomatis' => 'Uji otomatis',
        'Demo ke klien' => 'Demo ke klien',
        'Cek desain / dokumen' => 'Cek desain / dokumen',
    ];

    public string $versionId;

    /**
     * The one feature whose variables and values are loaded and shown; the others show only their summary, so the page
     * stays small however large the PRD gets.
     */
    public ?string $openFeatureId = null;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->authorizeAccess();

        $this->versionId = DB::transaction(fn (): string => $this->record->currentPrdVersion()->getKey());

        $this->fillForm();
    }

    /**
     * Fill with the record's attributes (not null) so the repeaters load their rows from the
     * database instead of falling back to their default empty items.
     */
    protected function fillForm(): void
    {
        $version = $this->getVersion();
        $this->featureSummaries = null;

        $this->form->record($version)->fill($version->attributesToArray());
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::getResource()::canEdit($this->record), 403);
    }

    public function getVersion(): PrdVersion
    {
        return PrdVersion::query()->findOrFail($this->versionId);
    }

    public function getTitle(): string|Htmlable
    {
        return 'PRD · '.$this->record->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $version = $this->getVersion();

        $line = "Versi {$version->label} · {$version->status->getLabel()}";

        if ($version->status === PrdVersionStatus::KandidatFinal) {
            $approval = $version->picApproval();
            $line .= $approval ? " · disetujui {$approval->pic?->name} {$approval->approved_at->translatedFormat('d M Y H:i')}" : ' · menunggu persetujuan PIC';
        }

        if ($version->status === PrdVersionStatus::Tersegel) {
            $line .= ' · disegel '.$version->sealed_at->translatedFormat('d M Y H:i').' · '.substr((string) $version->chain_hash, 0, 12).'…';
        }

        return $line;
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            CopyPromptAction::make('copyPrompts', fn (): array => $this->getVersion()->prdFeatures()->orderBy('position')->get()
                ->map(fn (PrdFeature $feature): array => ['title' => $feature->title, 'prompt' => AiPrompt::forFeature($feature)])
                ->all()),
            ActionGroup::make([
                Action::make('exportCsv')
                    ->label('Ekspor CSV')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->action(fn () => response()->streamDownload(
                        function (): void {
                            echo PrdCsv::export($this->getVersion());
                        },
                        str($this->record->name)->slug().'-prd-'.$this->getVersion()->label.'.csv',
                        ['Content-Type' => 'text/csv; charset=UTF-8'],
                    )),
                Action::make('importCsv')
                    ->label('Impor CSV')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(fn (): bool => $this->getVersion()->isEditable())
                    ->modalHeading('Impor PRD dari CSV')
                    ->modalDescription('Isi draf ini diganti persis seperti CSV: item yang ada di CSV diperbarui atau ditambahkan, item yang tidak ada di CSV dihapus. Ekspor dulu bila ingin menyimpan cadangan.')
                    ->modalSubmitActionLabel('Ganti isi PRD')
                    ->schema([
                        FileUpload::make('file')
                            ->label('File CSV')
                            ->disk('local')
                            ->directory('prd-imports')
                            ->visibility('private')
                            ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', '.csv'])
                            ->maxSize(2048)
                            ->required(),
                    ])
                    ->action(function (array $data, Action $action): void {
                        $this->saveCurrentForm();
                        $disk = Storage::disk('local');

                        try {
                            $counts = PrdCsv::import($this->getVersion(), (string) $disk->get($data['file']));
                        } catch (ValidationException $exception) {
                            Notification::make()->title('CSV tidak bisa diimpor')->body(implode("\n", collect($exception->errors())->flatten()->all()))->danger()->persistent()->send();
                            $action->halt();

                            return;
                        } finally {
                            $disk->delete($data['file']);
                        }

                        $this->fillForm();

                        Notification::make()
                            ->title('CSV diimpor')
                            ->body("Ditambah/diperbarui: {$counts['features']} fitur, {$counts['variables']} variabel, {$counts['values']} nilai, {$counts['scope']} lingkup, {$counts['nfrs']} NFR. Dihapus: {$counts['deleted']} item.")
                            ->success()
                            ->send();
                    }),
                Action::make('downloadCsvTemplate')
                    ->label('Unduh template CSV')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->action(fn () => response()->download(PrdCsv::templatePath(), 'template-prd.csv', ['Content-Type' => 'text/csv; charset=UTF-8'])),
            ])
                ->label('CSV')
                ->icon(Heroicon::OutlinedTableCells)
                ->color('gray')
                ->button(),
            Action::make('bulkDelete')
                ->label('Hapus massal')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn (): bool => $this->getVersion()->isEditable())
                ->fillForm(function (): array {
                    $this->saveCurrentForm();

                    return [];
                })
                ->modalHeading('Hapus massal isi PRD')
                ->modalDescription('Centang yang ingin dihapus dari draf ini. Menghapus fitur ikut menghapus variabel dan nilainya; menghapus variabel ikut menghapus nilainya.')
                ->modalSubmitActionLabel('Hapus yang dicentang')
                ->modalWidth('3xl')
                ->schema([
                    CheckboxList::make('feature_ids')
                        ->label('Fitur')
                        ->options(fn (): array => $this->getVersion()->prdFeatures()->orderBy('position')->pluck('title', 'id')->all())
                        ->bulkToggleable()
                        ->columns(2),
                    CheckboxList::make('variable_ids')
                        ->label('Variabel')
                        ->options(fn (): array => PrdVariable::query()
                            ->whereIn('prd_feature_id', $this->getVersion()->prdFeatures()->select('id'))
                            ->with('prdFeature')
                            ->get()
                            ->sortBy(fn (PrdVariable $variable): array => [$variable->prdFeature->position, $variable->position])
                            ->mapWithKeys(fn (PrdVariable $variable): array => [$variable->getKey() => $variable->prdFeature->title.' › '.$variable->name])
                            ->all())
                        ->bulkToggleable()
                        ->columns(2),
                    CheckboxList::make('scope_item_ids')
                        ->label('Di luar lingkup')
                        ->options(fn (): array => $this->getVersion()->prdScopeItems()->orderBy('position')->pluck('text', 'id')->map(fn (string $text): string => str($text)->limit(80)->toString())->all())
                        ->bulkToggleable(),
                    CheckboxList::make('nfr_ids')
                        ->label('NFR')
                        ->options(fn (): array => $this->getVersion()->prdNfrs()->orderBy('position')->get()->mapWithKeys(fn ($nfr): array => [$nfr->getKey() => "[{$nfr->category}] ".str($nfr->statement)->limit(70)])->all())
                        ->bulkToggleable(),
                ])
                ->action(function (array $data): void {
                    $version = $this->getVersion();
                    $deleted = 0;

                    DB::transaction(function () use ($version, $data, &$deleted): void {
                        $featureIds = $version->prdFeatures()->whereIn('id', $data['feature_ids'] ?? [])->pluck('id');
                        $deleted += PrdVariable::query()->whereIn('id', $data['variable_ids'] ?? [])->whereIn('prd_feature_id', $version->prdFeatures()->select('id'))->whereNotIn('prd_feature_id', $featureIds)->get()->each->delete()->count();
                        $deleted += $version->prdFeatures()->whereIn('id', $featureIds)->get()->each->delete()->count();
                        $deleted += $version->prdScopeItems()->whereIn('id', $data['scope_item_ids'] ?? [])->get()->each->delete()->count();
                        $deleted += $version->prdNfrs()->whereIn('id', $data['nfr_ids'] ?? [])->get()->each->delete()->count();

                        $this->renumber($version);
                        $version->refreshDerivedState();
                    });

                    $this->fillForm();

                    Notification::make()->title("{$deleted} item dihapus")->success()->send();
                }),
            Action::make('importFromBrief')
                ->label('Impor dari brief')
                ->fillForm(function (): array {
                    $this->saveCurrentForm();

                    return ['brief_item_ids' => []];
                })
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => $this->getVersion()->isEditable())
                ->modalDescription('Poin brief berjenis "Kandidat fitur" menjadi fitur baru di draf ini.')
                ->schema([
                    CheckboxList::make('brief_item_ids')
                        ->label('Kandidat fitur')
                        ->options(fn (): array => $this->importableBriefItems())
                        ->required()
                        ->bulkToggleable(),
                ])
                ->action(function (array $data): void {
                    $this->saveCurrentForm();
                    $count = $this->getVersion()->importBriefItems($data['brief_item_ids']);
                    $this->fillForm();

                    Notification::make()->title("{$count} fitur diimpor dari brief")->success()->send();
                }),
            Action::make('sendForReview')
                ->label('Kirim untuk diskusi')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (): bool => $this->getVersion()->isEditable())
                ->requiresConfirmation()
                ->modalHeading(fn (): string => "Kirim {$this->getVersion()->label} untuk diskusi?")
                ->modalDescription(fn (): string => $this->getVersion()->completenessReport()['is_complete']
                    ? 'PIC proyek bisa membaca dan mengomentari versi ini. Versi ini tidak bisa diubah lagi; revisi dilakukan di versi berikutnya.'
                    : 'PRD belum lolos gerbang kelengkapan. Versi ini tetap boleh dikirim dengan label "masih dalam diskusi". Versi ini tidak bisa diubah lagi; revisi dilakukan di versi berikutnya.')
                ->action(function (): void {
                    $this->saveCurrentForm();
                    $this->getVersion()->sendForReview();
                    $this->fillForm();

                    Notification::make()->title('PRD dikirim untuk diskusi')->success()->send();
                }),
            Action::make('createNextDraft')
                ->label('Buat versi berikutnya')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->visible(fn (): bool => $this->getVersion()->status === PrdVersionStatus::Review)
                ->requiresConfirmation()
                ->modalDescription('Seluruh isi versi ini disalin ke draf baru untuk direvisi. Versi ini menjadi "digantikan" dan tetap tersimpan.')
                ->action(function (): void {
                    $this->versionId = $this->getVersion()->createNextDraft()->getKey();
                    $this->fillForm();

                    Notification::make()->title("Draf {$this->getVersion()->label} dibuat")->success()->send();
                }),
            Action::make('proposeFinal')
                ->label('Usulkan final')
                ->icon(Heroicon::OutlinedFlag)
                ->color('success')
                ->visible(fn (): bool => $this->getVersion()->status === PrdVersionStatus::Review)
                ->requiresConfirmation()
                ->modalHeading(fn (): string => "Usulkan {$this->getVersion()->label} sebagai final?")
                ->modalDescription('Isi dibekukan dan di-hash. PIC klien lalu bisa menyetujui; setelah itu Anda menyetujui dan PRD tersegel otomatis.')
                ->action(function (Action $action): void {
                    $blockers = $this->getVersion()->finalBlockers();

                    if ($blockers !== []) {
                        Notification::make()
                            ->title('Belum bisa diusulkan final')
                            ->body(new HtmlString('<ul class="list-disc ps-4">'.collect($blockers)->map(fn (string $blocker): string => '<li>'.e($blocker).'</li>')->join('').'</ul>'))
                            ->danger()
                            ->persistent()
                            ->send();

                        $action->halt();
                    }

                    $this->getVersion()->proposeFinal();

                    Notification::make()->title('Diusulkan final, menunggu persetujuan PIC')->success()->send();
                }),
            Action::make('approveAndSeal')
                ->label('Setujui & segel')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('success')
                ->visible(fn (): bool => $this->getVersion()->status === PrdVersionStatus::KandidatFinal)
                ->disabled(fn (): bool => $this->getVersion()->picApproval() === null)
                ->tooltip(fn (): ?string => $this->getVersion()->picApproval() === null ? 'Menunggu persetujuan PIC klien dulu.' : null)
                ->requiresConfirmation()
                ->modalHeading('Setujui dan segel PRD?')
                ->modalDescription(fn (): string => 'Disetujui PIC: '.($this->getVersion()->picApproval()?->pic?->name ?? '—').'. Setelah disegel, isi tidak bisa diubah; perubahan hanya lewat change request. Hash: '.$this->getVersion()->content_sha256)
                ->action(function (): void {
                    $version = $this->getVersion();

                    $version->approveByAdmin(auth()->user(), (string) $version->content_sha256, (string) request()->ip(), (string) request()->userAgent());

                    Notification::make()->title("PRD tersegel sebagai {$version->fresh()->label}")->success()->send();
                }),
            Action::make('cancelCandidate')
                ->label('Batalkan kandidat')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->visible(fn (): bool => $this->getVersion()->status === PrdVersionStatus::KandidatFinal)
                ->modalDescription('Persetujuan yang sudah ada gugur. Isi disalin ke draf baru untuk direvisi.')
                ->schema([
                    Textarea::make('reason')->label('Alasan')->required(),
                ])
                ->action(function (array $data): void {
                    $this->versionId = $this->getVersion()->cancelCandidate($data['reason'])->getKey();
                    $this->fillForm();

                    Notification::make()->title("Kandidat dibatalkan, draf {$this->getVersion()->label} dibuat")->success()->send();
                }),
            Action::make('startChange')
                ->label('Revisi PRD')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => $this->getVersion()->status === PrdVersionStatus::Tersegel)
                ->requiresConfirmation()
                ->modalHeading('Revisi PRD?')
                ->modalDescription('Untuk koreksi isi PRD. Versi tersegel tetap utuh; draf baru harus disetujui ulang PIC, dan setelah disegel otomatis menjadi Lampiran A kontrak tanpa amandemen. Tambahan fitur atau biaya lewat Masukan klien → Permintaan → Change request (atau proyek lanjutan); ubah termin pembayaran hanya bila memang disepakati.')
                ->modalSubmitActionLabel('Buat draf revisi')
                ->action(function (): void {
                    $this->versionId = $this->getVersion()->createNextDraft()->getKey();
                    $this->fillForm();

                    Notification::make()->title("Draf {$this->getVersion()->label} dibuat")->success()->send();
                }),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function importableBriefItems(): array
    {
        return BriefItem::query()
            ->where('kind', BriefItemKind::KandidatFitur)
            ->whereNull('imported_to_feature_id')
            ->whereRelation('brief', 'project_id', $this->record->getKey())
            ->pluck('text', 'id')
            ->all();
    }

    public function form(Schema $schema): Schema
    {
        $isReadOnly = ! $this->getVersion()->isEditable();

        return $schema
            ->record($this->getVersion())
            ->statePath('data')
            ->disabled($isReadOnly)
            ->components([
                Grid::make(3)->schema([
                    Grid::make(1)
                        ->columnSpan(2)
                        ->schema([
                            $this->featuresSection(),
                            $this->scopeSection(),
                            $this->nfrSection(),
                        ]),
                    $this->completenessSection(),
                ]),
            ]);
    }

    private function featuresSection(): Section
    {
        return Section::make('Fitur')
            ->description('Setiap fitur punya variabel kemungkinan. Setiap nilai harus diputuskan (menjadi AC) atau dikecualikan dengan alasan.')
            ->schema([
                Repeater::make('prdFeatures')
                    ->hiddenLabel()
                    ->relationship()
                    ->orderColumn('position')
                    ->defaultItems(0)
                    ->collapsible()
                    ->cloneable()
                    ->addActionLabel('Tambah fitur')
                    ->itemLabel(fn (array $state, ?string $key = null): ?string => $this->featureLabel($state, $key))
                    ->extraItemActions([
                        Action::make('toggleFeature')
                            ->label(fn (array $arguments): string => ($arguments['item'] ?? null) === "record-{$this->openFeatureId}" ? 'Tutup variabel & nilai' : 'Buka variabel & nilai')
                            ->tooltip(fn (array $arguments): string => ($arguments['item'] ?? null) === "record-{$this->openFeatureId}" ? 'Tutup variabel & nilai' : 'Buka variabel & nilai')
                            ->icon(fn (array $arguments): Heroicon => ($arguments['item'] ?? null) === "record-{$this->openFeatureId}" ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedPencilSquare)
                            ->color('primary')
                            ->visible(fn (array $arguments): bool => str_starts_with((string) ($arguments['item'] ?? ''), 'record-'))
                            ->action(function (array $arguments): void {
                                $featureId = str((string) $arguments['item'])->after('record-')->toString();

                                $this->saveCurrentForm();
                                $this->openFeatureId = $this->openFeatureId === $featureId ? null : $featureId;
                                $this->fillForm();
                            }),
                    ])
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul fitur')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('description')
                            ->label('Deskripsi')
                            ->rows(2),
                        Select::make('payment_term_id')
                            ->label('Ditagih di termin')
                            ->helperText('Rencana milestone: termin ini ditagih setelah fitur ini diterima klien.')
                            ->options(fn (): array => $this->record->paymentTerms()->where('type', '!=', PaymentTermType::Dp)->orderBy('position')->pluck('label', 'id')->all())
                            ->visible(fn (): bool => $this->record->paymentTerms()->where('type', '!=', PaymentTermType::Dp)->exists()),
                        Repeater::make('prdVariables')
                            ->label('Variabel kemungkinan')
                            ->visible(fn (?PrdFeature $record): bool => $this->isFeatureOpen($record))
                            ->relationship(modifyQueryUsing: fn (Builder $query, ?PrdFeature $record): Builder => $this->isFeatureOpen($record) ? $query : $query->whereRaw('1 = 0'))
                            ->orderColumn('position')
                            ->defaultItems(0)
                            ->collapsible()
                            ->addActionLabel('Tambah variabel kemungkinan')
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                            ->schema([
                                Grid::make(2)->schema([
                                    TextInput::make('name')
                                        ->label('Variabel')
                                        ->placeholder('mis. Ukuran file')
                                        ->required()
                                        ->maxLength(255),
                                    TextInput::make('question')
                                        ->label('Pertanyaan ambiguitas')
                                        ->placeholder('Apa yang terjadi jika …?')
                                        ->maxLength(255),
                                ]),
                                Repeater::make('prdValues')
                                    ->label('Nilai')
                                    ->relationship()
                                    ->orderColumn('position')
                                    ->defaultItems(2)
                                    ->addActionLabel('Tambah nilai')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('value_label')
                                            ->label('Nilai')
                                            ->placeholder('mis. > 10 MB')
                                            ->required()
                                            ->maxLength(255),
                                        Select::make('verification_method')
                                            ->label('Cara membuktikan')
                                            ->helperText('Bagaimana nanti AC ini dibuktikan saat serah terima.')
                                            ->options(self::VerificationMethods)
                                            ->default('Uji manual')
                                            ->selectablePlaceholder(false),
                                        Textarea::make('decision')
                                            ->label('Keputusan (hasil teramati)')
                                            ->placeholder('ditolak dengan pesan batas ukuran')
                                            ->rows(2),
                                        Textarea::make('exclusion_reason')
                                            ->label('Atau: alasan dikecualikan')
                                            ->rows(2),
                                        Group::make()
                                            ->relationship(
                                                'clientQuestion',
                                                condition: fn (?array $state): bool => filled($state['options'] ?? null),
                                            )
                                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => [
                                                ...$data,
                                                'status' => ClientQuestionStatus::Terbuka,
                                            ])
                                            ->columnSpanFull()
                                            ->schema([
                                                TagsInput::make('options')
                                                    ->label('Tanyakan ke klien: opsi jawaban')
                                                    ->helperText('Isi bila Anda butuh keputusan klien untuk nilai ini. Kosongkan bila tidak ditanyakan.')
                                                    ->placeholder('Ketik opsi lalu Enter'),
                                            ]),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    private function scopeSection(): Section
    {
        return Section::make('Di luar cakupan (out of scope)')
            ->description('Hanya hal yang wajar diasumsikan klien termasuk. Sisanya dicakup pasal sapu jagat di kontrak.')
            ->collapsible()
            ->schema([
                Repeater::make('prdScopeItems')
                    ->hiddenLabel()
                    ->relationship()
                    ->orderColumn('position')
                    ->defaultItems(0)
                    ->addActionLabel('Tambah item')
                    ->columns(4)
                    ->schema([
                        Select::make('type')
                            ->label('Jenis')
                            ->options(ScopeItemType::class)
                            ->default(ScopeItemType::TidakDikerjakan)
                            ->required()
                            ->live(),
                        Textarea::make('text')
                            ->label('Uraian')
                            ->rows(2)
                            ->required()
                            ->columnSpan(3),
                        TextInput::make('estimate_min')
                            ->label('Estimasi min')
                            ->prefix('Rp')
                            ->numeric()
                            ->minValue(0)
                            ->visible(fn ($get): bool => $get('type') === ScopeItemType::FaseBerikutnya || $get('type') === ScopeItemType::FaseBerikutnya->value)
                            ->columnSpan(2),
                        TextInput::make('estimate_max')
                            ->label('Estimasi maks')
                            ->prefix('Rp')
                            ->numeric()
                            ->gte('estimate_min')
                            ->visible(fn ($get): bool => $get('type') === ScopeItemType::FaseBerikutnya || $get('type') === ScopeItemType::FaseBerikutnya->value)
                            ->columnSpan(2),
                    ]),
            ]);
    }

    private function nfrSection(): Section
    {
        return Section::make('Kebutuhan non-fungsional (NFR)')
            ->description('Performa, keamanan, browser yang didukung. Wajib berangka.')
            ->collapsible()
            ->collapsed()
            ->schema([
                Repeater::make('prdNfrs')
                    ->hiddenLabel()
                    ->relationship()
                    ->orderColumn('position')
                    ->defaultItems(0)
                    ->addActionLabel('Tambah NFR')
                    ->columns(2)
                    ->schema([
                        TextInput::make('category')
                            ->label('Kategori')
                            ->placeholder('Performa')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('threshold')
                            ->label('Ambang')
                            ->placeholder('LCP < 2,5 detik')
                            ->maxLength(255),
                        Textarea::make('statement')
                            ->label('Pernyataan')
                            ->rows(2)
                            ->required(),
                        TextInput::make('measurement')
                            ->label('Cara ukur')
                            ->placeholder('Lighthouse, simulasi 4G')
                            ->maxLength(255),
                    ]),
            ]);
    }

    private function completenessSection(): Section
    {
        return Section::make('Gerbang kelengkapan')
            ->description('Diperbarui setiap kali PRD disimpan.')
            ->columnSpan(1)
            ->schema([
                TextEntry::make('completeness')
                    ->hiddenLabel()
                    ->state(fn (): HtmlString => $this->renderCompleteness()),
            ]);
    }

    private function renderCompleteness(): HtmlString
    {
        $report = $this->getVersion()->completenessReport();
        $percent = $report['total_values'] > 0 ? (int) round($report['decided_values'] / $report['total_values'] * 100) : 0;

        $list = fn (string $title, array $items): string => $items === []
            ? ''
            : '<p style="margin-top:.75rem;font-weight:600">'.e($title).' ('.count($items).')</p><ul style="list-style:disc;padding-left:1.25rem">'
                .implode('', array_map(fn (string $item): string => '<li>'.e($item).'</li>', $items))
                .'</ul>';

        return new HtmlString(
            '<p><strong>'.$report['decided_values'].' dari '.$report['total_values'].'</strong> nilai diputuskan ('.$percent.'%) · '
            .$report['acceptance_criteria'].' AC</p>'
            .($report['is_complete'] ? '<p style="margin-top:.5rem;color:rgb(22 163 74);font-weight:600">Lolos gerbang. Siap dikirim untuk diskusi.</p>' : '')
            .$list('Masalah', $report['errors'])
            .$list('Masih ambigu', $report['ambiguous'])
            .$list('Kata kabur tanpa angka', $report['vague'])
            .$list('Tanpa cara membuktikan', $report['missing_verification'])
            .$this->renderAcceptanceCriteria()
        );
    }

    /**
     * The generated AC sentences, so the admin reads exactly what the client will approve.
     */
    private function renderAcceptanceCriteria(): string
    {
        $values = PrdValue::query()
            ->whereNotNull('ac_code')
            ->whereHas('prdVariable.prdFeature', fn (Builder $query): Builder => $query->where('prd_version_id', $this->versionId))
            ->with('prdVariable.prdFeature')
            ->get()
            ->sortBy('ac_code', SORT_NATURAL);

        if ($values->isEmpty()) {
            return '<p style="margin-top:.75rem;opacity:.7">AC muncul di sini setelah ada nilai yang diputuskan dan PRD disimpan.</p>';
        }

        return '<p style="margin-top:1rem;font-weight:600">Pratinjau AC</p><ol style="padding-left:0;list-style:none">'
            .$values->map(fn (PrdValue $value): string => '<li style="margin-top:.5rem"><strong>'.e($value->ac_code).'</strong> '
                .e($value->acceptanceCriterionText())
                .' <span style="opacity:.7">('.e($value->verification_method ?? 'belum ada cara membuktikan').')</span></li>')
                ->implode('')
            .'</ol>';
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Simpan PRD')
                                ->submit('save')
                                ->visible(fn (): bool => $this->getVersion()->isEditable()),
                        ]),
                    ]),
            ]);
    }

    /**
     * Persist the form into the current draft. Actions call this first so unsaved edits are kept.
     */
    /**
     * Close the gaps bulk deletion leaves in the order columns.
     */
    private function renumber(PrdVersion $version): void
    {
        foreach ([$version->prdFeatures(), $version->prdScopeItems(), $version->prdNfrs()] as $relation) {
            $relation->orderBy('position')->get()->values()->each(fn ($item, int $index) => $item->updateQuietly(['position' => $index + 1]));
        }

        foreach ($version->prdFeatures()->with('prdVariables')->get() as $feature) {
            $feature->prdVariables->sortBy('position')->values()->each(fn (PrdVariable $variable, int $index) => $variable->updateQuietly(['position' => $index + 1]));
        }
    }

    /**
     * New, unsaved features are edited in full; saved ones only when opened.
     */
    private function isFeatureOpen(?PrdFeature $feature): bool
    {
        return $feature === null || ! $feature->exists || $feature->getKey() === $this->openFeatureId;
    }

    /**
     * @var array<string, array{variables: int, values: int, open: int}>|null
     */
    private ?array $featureSummaries = null;

    /**
     * @param  array<string, mixed>  $state
     */
    private function featureLabel(array $state, ?string $key): ?string
    {
        $title = $state['title'] ?? null;

        if (! str_starts_with((string) $key, 'record-')) {
            return $title;
        }

        $featureId = substr((string) $key, strlen('record-'));

        $this->featureSummaries ??= PrdVariable::query()
            ->whereIn('prd_feature_id', $this->getVersion()->prdFeatures()->select('id'))
            ->withCount(['prdValues', 'prdValues as open_values_count' => fn (Builder $query): Builder => $query->whereNull('decision')->whereNull('exclusion_reason')])
            ->get()
            ->groupBy('prd_feature_id')
            ->map(fn ($variables): array => ['variables' => $variables->count(), 'values' => (int) $variables->sum('prd_values_count'), 'open' => (int) $variables->sum('open_values_count')])
            ->all();

        $summary = $this->featureSummaries[$featureId] ?? ['variables' => 0, 'values' => 0, 'open' => 0];

        return "{$title} · {$summary['variables']} variabel · {$summary['values']} nilai".($summary['open'] > 0 ? " · {$summary['open']} belum diputuskan" : '');
    }

    private function saveCurrentForm(): void
    {
        $version = $this->getVersion();

        if (! $version->isEditable()) {
            return;
        }

        DB::transaction(function () use ($version): void {
            $this->form->record($version)->getState();
            $version->refreshDerivedState();
        });
    }

    public function save(): void
    {
        $version = $this->getVersion();

        abort_unless($version->isEditable(), 403);

        $this->saveCurrentForm();
        $this->fillForm();

        Notification::make()
            ->title('PRD disimpan')
            ->success()
            ->send();
    }
}

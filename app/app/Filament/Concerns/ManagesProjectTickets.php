<?php

namespace App\Filament\Concerns;

use App\Support\AiPrompt;
use App\Filament\Actions\CopyPromptAction;
use App\Enums\TicketSeverity;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Problems reported after delivery (M12), shared by the admin and client panels.
 * The client reports and confirms; the admin triages, asks, and resolves.
 *
 * @property Project $record
 */
trait ManagesProjectTickets
{
    abstract protected function isTeam(): bool;

    protected function ticketsTable(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->record->tickets()->with('reporter')->withCount(['tasks', 'tasks as done_tasks_count' => fn (Builder $query): Builder => $query->whereNotNull('completed_at')])->getQuery())
            ->defaultSort('number', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedLifebuoy)
            ->emptyStateHeading('Belum ada tiket')
            ->emptyStateDescription('Menemukan error atau ada yang tidak berjalan semestinya? Laporkan di sini.')
            ->columns([
                TextColumn::make('number')
                    ->label('No.')
                    ->formatStateUsing(fn (int $state): string => '#'.$state)
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Tiket')
                    ->searchable()
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (Ticket $record): string => 'oleh '.($record->reporter?->name ?? '—').' · '.$record->created_at->translatedFormat('d M Y')),
                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->description(fn (Ticket $record): ?string => $record->severity?->getLabel(), position: 'below'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Ticket $record): string => $record->close_reason?->getLabel() ?? $record->status->getLabel())
                    ->color(fn (Ticket $record): string => $record->close_reason?->getColor() ?? $record->status->getColor())
                    ->description(fn (Ticket $record): ?string => $record->auto_close_at ? 'Tutup otomatis '.$record->auto_close_at->translatedFormat('d M H:i') : null, position: 'below'),
                TextColumn::make('tasks_count')
                    ->label('Task')
                    ->visible(fn (): bool => $this->isTeam())
                    ->formatStateUsing(fn (Ticket $record): string => $record->tasks_count ? "{$record->done_tasks_count}/{$record->tasks_count} selesai" : '—'),
                TextColumn::make('updated_at')
                    ->label('Aktivitas terakhir')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                Filter::make('open')
                    ->label('Hanya yang belum ditutup')
                    ->default()
                    ->query(fn (Builder $query): Builder => $query->where('status', '!=', TicketStatus::Ditutup)),
            ])
            ->headerActions([
                Action::make('openTicket')
                    ->label('Laporkan masalah')
                    ->icon(Heroicon::OutlinedPlus)
                    ->modalHeading('Laporkan masalah')
                    ->modalDescription(fn (): string => $this->warrantyNote())
                    ->modalSubmitActionLabel('Kirim tiket')
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul singkat')
                            ->placeholder('Contoh: Tombol simpan di Master Bahan tidak merespons')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('description')
                            ->label('Apa yang terjadi?')
                            ->placeholder("Langkah yang dilakukan, apa yang diharapkan, dan apa yang terjadi.\nContoh: Buka Master Bahan → isi nama → klik Simpan → tidak ada reaksi.")
                            ->rows(5)
                            ->required(),
                        Select::make('severity')
                            ->label('Seberapa mengganggu?')
                            ->options(TicketSeverity::class)
                            ->default(TicketSeverity::Sedang->value),
                        FileUpload::make('attachments')
                            ->label('Screenshot (opsional)')
                            ->disk('local')
                            ->directory('tickets')
                            ->visibility('private')
                            ->multiple()
                            ->maxFiles(5)
                            ->maxSize(10240)
                            ->acceptedFileTypes(['image/*', 'application/pdf', 'video/mp4']),
                    ])
                    ->action(function (array $data): void {
                        $ticket = Ticket::open(
                            $this->record,
                            $this->currentUser(),
                            $data['title'],
                            $data['description'],
                            array_values((array) ($data['attachments'] ?? [])),
                            $this->severityFrom($data['severity'] ?? null),
                        );

                        Notification::make()->title("Tiket {$ticket->code()} terkirim")->body('Tim akan meninjau dan memberi kabar di sini.')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('viewTicket')
                    ->label('Buka')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->slideOver()
                    ->modalWidth('lg')
                    ->modalHeading(fn (Ticket $record): string => "{$record->code()} · {$record->title}")
                    ->modalContent(fn (Ticket $record) => view('filament.partials.ticket-thread', [
                        'ticket' => $record->load(['ticketEvents.actor', 'attachments', 'reporter', 'duplicateOf', 'forumThread']),
                    ]))
                    ->modalSubmitActionLabel('Kirim pesan')
                    ->modalSubmitAction(fn (Ticket $record, Action $action): Action|false => $record->status === TicketStatus::Ditutup ? false : $action)
                    ->schema(fn (Ticket $record): array => $record->status === TicketStatus::Ditutup ? [] : [
                        Textarea::make('body')->label('Pesan')->rows(3)->required(),
                    ])
                    ->action(function (Ticket $record, array $data): void {
                        $record->reply($this->currentUser(), $data['body']);

                        Notification::make()->title('Pesan terkirim')->success()->send();
                    }),
                ...($this->isTeam() ? $this->teamTicketActions() : $this->clientTicketActions()),
            ]);
    }

    /**
     * @return list<Action>
     */
    protected function teamTicketActions(): array
    {
        return [
            CopyPromptAction::make('copyTicketPrompt', fn (Ticket $record): array => [
                ['title' => "Tiket {$record->code()} · {$record->title}", 'prompt' => AiPrompt::forTicket($record)],
            ])->iconButton()->tooltip('Salin prompt AI'),
            Action::make('triageTicket')
                ->label('Tinjau')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('warning')
                ->visible(fn (Ticket $record): bool => in_array($record->status, [TicketStatus::Baru, TicketStatus::Ditriase, TicketStatus::MenungguInfoKlien], true))
                ->modalHeading(fn (Ticket $record): string => "Tinjau tiket {$record->code()}")
                ->modalDescription(fn (): string => $this->warrantyNote())
                ->fillForm(fn (Ticket $record): array => [
                    'type' => $record->type === TicketType::BelumTriase ? TicketType::Bug->value : $record->type->value,
                    'severity' => $record->severity?->value,
                ])
                ->schema(fn (Ticket $record): array => [
                    Radio::make('type')
                        ->label('Ini termasuk')
                        ->options(collect(TicketType::cases())->reject(fn (TicketType $type): bool => $type === TicketType::BelumTriase)->mapWithKeys(fn (TicketType $type): array => [$type->value => $type->getLabel()])->all())
                        ->descriptions([
                            TicketType::Bug->value => 'Fitur tidak berjalan sesuai PRD. Otomatis dibuat task Bug di Backlog.',
                            TicketType::BukanMasalah->value => 'Pertanyaan cara pakai, dsb. Jawab di catatan; klien diminta konfirmasi.',
                            TicketType::Duplikat->value => 'Sudah dilaporkan di tiket lain. Tiket ditutup dan ditautkan.',
                            TicketType::Cr->value => 'Permintaan baru/perubahan. Dipindah ke Permintaan untuk diputuskan (CR, bonus, nanti).',
                        ])
                        ->required()
                        ->live(),
                    Select::make('severity')
                        ->label('Tingkat')
                        ->options(TicketSeverity::class)
                        ->visible(fn (Get $get): bool => $get('type') === TicketType::Bug->value),
                    Select::make('duplicate_of_id')
                        ->label('Duplikat dari')
                        ->options($this->record->tickets()->whereKeyNot($record->getKey())->orderByDesc('number')->get()->mapWithKeys(fn (Ticket $ticket): array => [$ticket->getKey() => "{$ticket->code()} · {$ticket->title}"])->all())
                        ->searchable()
                        ->required()
                        ->visible(fn (Get $get): bool => $get('type') === TicketType::Duplikat->value),
                    Textarea::make('note')
                        ->label('Catatan untuk klien')
                        ->placeholder(fn (Get $get): string => $get('type') === TicketType::BukanMasalah->value ? 'Jawaban / cara melakukannya' : 'Contoh: Terkonfirmasi, sedang kami perbaiki.')
                        ->rows(3)
                        ->required(),
                ])
                ->action(function (Ticket $record, array $data): void {
                    $type = $data['type'] instanceof TicketType ? $data['type'] : TicketType::from($data['type']);

                    $record->triage(
                        $this->currentUser(),
                        $type,
                        $data['note'],
                        $this->severityFrom($data['severity'] ?? null),
                        isset($data['duplicate_of_id']) ? Ticket::query()->find($data['duplicate_of_id']) : null,
                    );

                    Notification::make()->title('Tiket ditinjau: '.$type->getLabel())->success()->send();
                }),
            Action::make('requestInfo')
                ->label('Minta info')
                ->icon(Heroicon::OutlinedQuestionMarkCircle)
                ->color('gray')
                ->visible(fn (Ticket $record): bool => in_array($record->status, [TicketStatus::Baru, TicketStatus::Ditriase, TicketStatus::Dikerjakan], true))
                ->modalDescription('Tiket menunggu jawaban klien. Bila klien diam sampai batas tutup otomatis, tiket ditutup sebagai "Tidak dapat diproses".')
                ->schema([
                    Textarea::make('question')->label('Info yang dibutuhkan')->rows(3)->required(),
                ])
                ->action(function (Ticket $record, array $data): void {
                    $record->requestInfo($this->currentUser(), $data['question']);

                    Notification::make()->title('Permintaan info terkirim')->success()->send();
                }),
            Action::make('resolveTicket')
                ->label('Tandai selesai')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Ticket $record): bool => in_array($record->status, [TicketStatus::Ditriase, TicketStatus::Dikerjakan], true))
                ->modalDescription(fn (Ticket $record): string => ($record->tasks()->whereNull('completed_at')->exists() ? 'Masih ada task tiket ini yang belum selesai di papan. ' : '').'Klien diminta mengonfirmasi; bila diam sampai batas waktu, tiket ditutup sebagai "Selesai (tanpa konfirmasi)".')
                ->schema([
                    Textarea::make('evidence')
                        ->label('Apa yang diperbaiki')
                        ->placeholder('Contoh: Validasi tombol Simpan diperbaiki, data kini tersimpan.')
                        ->rows(3)
                        ->required(),
                    TextInput::make('environment')
                        ->label('Sudah terpasang di')
                        ->placeholder('Contoh: https://staging.contoh.id atau Produksi')
                        ->maxLength(255),
                ])
                ->action(function (Ticket $record, array $data): void {
                    $record->resolve($this->currentUser(), $data['evidence'], $data['environment'] ?? null);

                    Notification::make()->title('Menunggu konfirmasi klien')->success()->send();
                }),
        ];
    }

    /**
     * @return list<Action>
     */
    protected function clientTicketActions(): array
    {
        return [
            Action::make('confirmTicket')
                ->label('Sudah beres')
                ->icon(Heroicon::OutlinedHandThumbUp)
                ->color('success')
                ->visible(fn (Ticket $record): bool => $record->status === TicketStatus::MenungguKonfirmasi)
                ->requiresConfirmation()
                ->modalHeading('Masalah sudah beres?')
                ->modalDescription('Tiket akan ditutup. Bila muncul lagi, Anda masih bisa membukanya kembali dalam beberapa hari.')
                ->action(function (Ticket $record): void {
                    $record->confirm($this->currentUser());

                    Notification::make()->title('Terima kasih, tiket ditutup')->success()->send();
                }),
            Action::make('reopenTicket')
                ->label(fn (Ticket $record): string => $record->status === TicketStatus::Ditutup ? 'Buka kembali' : 'Masih bermasalah')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('danger')
                ->visible(fn (Ticket $record): bool => $record->canBeReopened())
                ->schema([
                    Textarea::make('reason')->label('Apa yang masih terjadi?')->rows(3)->required(),
                ])
                ->action(function (Ticket $record, array $data): void {
                    $record->reopen($this->currentUser(), $data['reason']);

                    Notification::make()->title('Tiket dibuka kembali')->body('Tim akan memeriksa lagi.')->success()->send();
                }),
        ];
    }

    protected function severityFrom(TicketSeverity|string|null $value): ?TicketSeverity
    {
        return $value instanceof TicketSeverity ? $value : TicketSeverity::tryFrom((string) $value);
    }

    protected function warrantyNote(): string
    {
        $endsOn = $this->record->warrantyEndsOn();

        return match (true) {
            $endsOn === null => 'Belum ada BAST, jadi masa garansi belum berjalan.',
            $endsOn->isPast() => 'Masa garansi berakhir '.$endsOn->translatedFormat('d M Y').'. Perbaikan bug di luar garansi bisa dikenai biaya.',
            default => 'Dalam masa garansi sampai '.$endsOn->translatedFormat('d M Y').'.',
        };
    }

    protected function currentUser(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}

<?php

namespace App\Filament\Concerns;

use App\Enums\ForumProcessedAction;
use App\Enums\ForumThreadLabel;
use App\Enums\ForumThreadStatus;
use App\Enums\PrdVersionStatus;
use App\Models\BriefItem;
use App\Models\ForumThread;
use App\Models\Project;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Client requests for something new or changed, shared by the admin and client panels (M08).
 * Every request gets an explicit, recorded decision from the admin.
 *
 * @property Project $record
 */
trait ManagesProjectRequests
{
    /**
     * Only the admin decides what a request becomes.
     */
    abstract protected function canDecideRequests(): bool;

    protected function requestsTable(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->record->forumThreads()
                ->where('label', ForumThreadLabel::Kebutuhan)
                ->with('author')
                ->withCount('forumPosts')
                ->getQuery())
            ->defaultSort('updated_at', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedInboxArrowDown)
            ->emptyStateHeading('Belum ada permintaan')
            ->emptyStateDescription('Ingin menambah atau mengubah sesuatu? Ajukan di sini, tim akan meninjau dan memberi keputusan.')
            ->columns([
                TextColumn::make('title')
                    ->label('Permintaan')
                    ->searchable()
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (ForumThread $record): string => 'oleh '.($record->author?->name ?? '—').' · '.$record->created_at->translatedFormat('d M Y')),
                TextColumn::make('decision')
                    ->label('Keputusan')
                    ->badge()
                    ->state(fn (ForumThread $record): string => $record->processed_action?->getLabel() ?? 'Menunggu keputusan')
                    ->color(fn (ForumThread $record): string => $record->processed_action?->getColor() ?? 'info')
                    ->description(fn (ForumThread $record): ?string => collect([
                        $record->cr_amount ? 'Rp '.number_format($record->cr_amount, 0, ',', '.') : null,
                        $record->processed_reason,
                        $record->linked instanceof BriefItem ? 'Dibawa ke proyek '.$record->linked->brief?->project?->name : null,
                    ])->filter()->join(' · ') ?: null, position: 'below')
                    ->wrap(),
                TextColumn::make('forum_posts_count')
                    ->label('Pesan')
                    ->numeric(),
                TextColumn::make('updated_at')
                    ->label('Aktivitas terakhir')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        ForumThreadStatus::Terbuka->value => 'Menunggu keputusan',
                        ForumThreadStatus::Diproses->value => 'Sudah diputuskan',
                    ]),
            ])
            ->headerActions([
                Action::make('submitRequest')
                    ->label('Ajukan permintaan')
                    ->icon(Heroicon::OutlinedPlus)
                    ->modalHeading('Ajukan permintaan')
                    ->modalDescription('Ceritakan apa yang ingin ditambah atau diubah dan alasannya. Tim akan meninjau dan memberi keputusan.')
                    ->modalSubmitActionLabel('Kirim permintaan')
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul singkat')
                            ->placeholder('Contoh: Ekspor laporan ke Excel')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('body')
                            ->label('Detail')
                            ->placeholder('Apa yang dibutuhkan, siapa yang memakai, dan kenapa penting?')
                            ->rows(5)
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        ForumThread::start($this->record, $this->currentUser(), $data['title'], ForumThreadLabel::Kebutuhan, $data['body']);

                        Notification::make()->title('Permintaan terkirim')->body('Tim akan meninjau dan memberi kabar di sini.')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('openRequest')
                    ->label('Buka')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->slideOver()
                    ->modalWidth('lg')
                    ->modalHeading(fn (ForumThread $record): string => $record->title)
                    ->modalContent(fn (ForumThread $record) => view('filament.partials.forum-thread', [
                        'thread' => $record->load(['forumPosts.author']),
                    ]))
                    ->modalSubmitActionLabel('Kirim pesan')
                    ->schema([
                        Textarea::make('body')->label('Tanggapan')->rows(3)->required(),
                    ])
                    ->action(function (ForumThread $record, array $data): void {
                        $record->reply($this->currentUser(), $data['body']);

                        Notification::make()->title('Pesan terkirim')->success()->send();
                    }),
                Action::make('decideRequest')
                    ->label(fn (ForumThread $record): string => $record->processed_action ? 'Ubah keputusan' : 'Putuskan')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('warning')
                    ->visible(fn (): bool => $this->canDecideRequests())
                    ->modalHeading('Keputusan permintaan')
                    ->modalDescription(fn (): string => $this->prdIsSealed()
                        ? 'PRD proyek ini sudah disegel. Perubahan berarti biasanya jadi change request, perubahan kecil bisa jadi bonus.'
                        : 'PRD belum disegel, jadi permintaan bisa langsung masuk draf berikutnya.')
                    ->fillForm(fn (ForumThread $record): array => [
                        'action' => $record->processed_action?->value ?? ($this->prdIsSealed() ? ForumProcessedAction::ChangeRequest->value : ForumProcessedAction::PerubahanPrd->value),
                        'reason' => $record->processed_reason,
                        'done_criteria' => collect($record->done_criteria ?? [])->map(fn (string $item): array => ['text' => $item])->all(),
                        'cr_amount' => $record->cr_amount,
                    ])
                    ->schema([
                        Radio::make('action')
                            ->label('Keputusan')
                            ->options(ForumProcessedAction::class)
                            ->required()
                            ->live(),
                        Textarea::make('reason')
                            ->label('Catatan untuk klien')
                            ->helperText('Terlihat oleh klien. Untuk change request, sebutkan perkiraan biaya/waktu.')
                            ->rows(3)
                            ->required(fn (Get $get): bool => $this->decisionFrom($get('action'))?->requiresReason() ?? false),
                        TextInput::make('cr_amount')
                            ->label('Nominal change request')
                            ->helperText('Ditagih lewat "Invoice CR" setelah CR ini diterima klien bersama milestone-nya.')
                            ->prefix('Rp')
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->visible(fn (Get $get): bool => $this->decisionFrom($get('action')) === ForumProcessedAction::ChangeRequest),
                        Repeater::make('done_criteria')
                            ->label('Kriteria selesai')
                            ->helperText('Kapan ini dianggap selesai? Tulis yang bisa dicek klien saat penerimaan, misalnya "Tombol Cetak menghasilkan PDF A4".')
                            ->simple(TextInput::make('text')->required()->maxLength(500))
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('Tambah kriteria')
                            ->visible(fn (Get $get): bool => in_array($this->decisionFrom($get('action')), [ForumProcessedAction::Bonus, ForumProcessedAction::ChangeRequest], true)),
                    ])
                    ->action(function (ForumThread $record, array $data): void {
                        $action = $this->decisionFrom($data['action']);

                        $record->process(
                            $action,
                            $data['reason'] ?? null,
                            collect($data['done_criteria'] ?? [])->map(fn (mixed $item): ?string => is_array($item) ? ($item['text'] ?? null) : $item)->filter()->values()->all(),
                            isset($data['cr_amount']) ? (int) $data['cr_amount'] : null,
                        );

                        Notification::make()->title('Keputusan disimpan: '.$action->getLabel())->success()->send();
                    }),
            ]);
    }

    protected function decisionFrom(ForumProcessedAction|string|null $value): ?ForumProcessedAction
    {
        return $value instanceof ForumProcessedAction ? $value : ForumProcessedAction::tryFrom((string) $value);
    }

    protected function prdIsSealed(): bool
    {
        return (bool) $this->record->prd?->prdVersions()->where('status', PrdVersionStatus::Tersegel)->exists();
    }

    protected function currentUser(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}

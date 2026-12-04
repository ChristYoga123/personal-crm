<?php

namespace App\Filament\Admin\Resources\Projects\Pages;

use App\Filament\Admin\Resources\Projects\ProjectResource;
use App\Models\Comment;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Admin inbox of PRD comments from every version of the project (M08).
 *
 * @property Project $record
 */
class ProjectDiscussion extends Page implements HasTable
{
    use \App\Filament\Concerns\KeepsSubNavigationOrder;

    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'Diskusi';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleOvalLeftEllipsis;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::getResource()::canEdit($this->record), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Diskusi PRD · '.$this->record->name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Comment::query()
                ->whereNull('parent_id')
                ->whereRelation('prdVersion.prd', 'project_id', $this->record->getKey())
                ->with(['prdVersion', 'commentable', 'author'])
                ->withCount('replies'))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada komentar')
            ->columns([
                TextColumn::make('prdVersion.label')->label('Versi')->badge(),
                TextColumn::make('target')
                    ->label('Bagian')
                    ->state(fn (Comment $record): string => $record->targetLabel())
                    ->wrap(),
                TextColumn::make('body')
                    ->label('Komentar')
                    ->limit(80)
                    ->wrap()
                    ->description(fn (Comment $record): string => ($record->author?->name ?? '—').' · '.$record->created_at->translatedFormat('d M Y H:i')),
                TextColumn::make('replies_count')->label('Balasan')->numeric(),
                IconColumn::make('resolved_at')
                    ->label('Selesai')
                    ->boolean()
                    ->state(fn (Comment $record): bool => $record->resolved_at !== null),
            ])
            ->filters([
                TernaryFilter::make('resolved')
                    ->label('Status')
                    ->placeholder('Semua')
                    ->trueLabel('Sudah selesai')
                    ->falseLabel('Belum selesai')
                    ->default(false)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('resolved_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('resolved_at'),
                    ),
                SelectFilter::make('prd_version_id')
                    ->label('Versi')
                    ->relationship('prdVersion', 'label', fn (Builder $query): Builder => $query->whereRelation('prd', 'project_id', $this->record->getKey())),
            ])
            ->recordActions([
                Action::make('reply')
                    ->label('Balas')
                    ->visible(fn (Comment $record): bool => $record->prdVersion->acceptsClientComments())
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->modalHeading(fn (Comment $record): string => $record->targetLabel())
                    ->modalContent(fn (Comment $record) => view('filament.partials.comment-thread', [
                        'comments' => collect([$record->load('replies.author')]),
                    ]))
                    ->modalSubmitActionLabel('Kirim balasan')
                    ->schema([
                        Textarea::make('body')->label('Balasan')->rows(3)->required(),
                    ])
                    ->action(function (Comment $record, array $data): void {
                        /** @var User $user */
                        $user = auth()->user();

                        $record->prdVersion->addComment($user, $data['body'], parent: $record);

                        Notification::make()->title('Balasan terkirim')->success()->send();
                    }),
                Action::make('resolve')
                    ->visible(fn (Comment $record): bool => $record->prdVersion->acceptsClientComments())
                    ->label(fn (Comment $record): string => $record->resolved_at ? 'Buka lagi' : 'Tandai selesai')
                    ->icon(fn (Comment $record): Heroicon => $record->resolved_at ? Heroicon::OutlinedArrowPath : Heroicon::OutlinedCheck)
                    ->color(fn (Comment $record): string => $record->resolved_at ? 'gray' : 'success')
                    ->action(fn (Comment $record) => $record->update($record->resolved_at
                        ? ['resolved_at' => null, 'resolved_by' => null]
                        : ['resolved_at' => now(), 'resolved_by' => auth()->id()])),
            ]);
    }
}

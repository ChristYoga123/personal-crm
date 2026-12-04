<?php

namespace App\Filament\Admin\Resources\Projects\RelationManagers;

use App\Enums\BriefItemKind;
use App\Models\Brief;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BriefsRelationManager extends RelationManager
{
    protected static string $relationship = 'briefs';

    protected static ?string $title = 'Brief';

    protected static ?string $modelLabel = 'brief';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')
                    ->label('Judul')
                    ->placeholder('Rapat kickoff')
                    ->required()
                    ->maxLength(255),
                DateTimePicker::make('meeting_at')
                    ->label('Waktu rapat')
                    ->seconds(false),
                MarkdownEditor::make('body')
                    ->label('Catatan rapat')
                    ->helperText('Internal: klien tidak pernah melihat catatan ini.')
                    ->columnSpanFull(),
                Repeater::make('briefItems')
                    ->label('Poin')
                    ->relationship()
                    ->defaultItems(0)
                    ->addActionLabel('Tambah poin')
                    ->columns(6)
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('text')
                            ->label('Poin')
                            ->rows(2)
                            ->required()
                            ->columnSpan(4),
                        Select::make('kind')
                            ->label('Jenis')
                            ->options(BriefItemKind::class)
                            ->default(BriefItemKind::Catatan)
                            ->required()
                            ->columnSpan(1),
                        Toggle::make('is_published')
                            ->label('Tampil ke klien')
                            ->inline(false)
                            ->columnSpan(1),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('meeting_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('Judul')
                    ->searchable(),
                TextColumn::make('meeting_at')
                    ->label('Waktu rapat')
                    ->dateTime('j M Y H:i')
                    ->sortable(),
                TextColumn::make('candidate_items_count')
                    ->label('Kandidat fitur')
                    ->counts([
                        'briefItems as candidate_items_count' => fn (Builder $query): Builder => $query->where('kind', BriefItemKind::KandidatFitur),
                    ]),
                TextColumn::make('createdBy.name')
                    ->label('Dibuat oleh'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah brief')
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'created_by' => auth()->id()]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (Brief $record): bool => $record->briefItems()->whereNotNull('imported_to_feature_id')->exists()),
            ]);
    }
}

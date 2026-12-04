<?php

namespace App\Filament\Admin\Pages;

use App\Enums\ClauseRiskLevel;
use App\Models\Clause;
use App\Support\DefaultClauses;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * The versioned clause library contracts are drafted from (M10). Editing text makes a new version;
 * sealed contracts keep the text they were sealed with.
 */
class ClauseLibrary extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Pustaka pasal';

    protected static ?string $title = 'Pustaka pasal';

    protected static ?string $slug = 'clauses';

    public function mount(): void
    {
        Clause::ensureDefaults();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Clause::query()->with('currentVersion'))
            ->defaultSort('code')
            ->paginated(false)
            ->columns([
                TextColumn::make('code')->label('Kode')->sortable(),
                TextColumn::make('title')->label('Pasal')->searchable()->weight('medium')
                    ->description(fn (Clause $record): string => str($record->currentVersion?->body)->limit(110)->toString()),
                IconColumn::make('is_required')->label('Wajib')->boolean(),
                TextColumn::make('risk_level')->label('Risiko')->badge(),
                TextColumn::make('currentVersion.version')->label('Versi')->prefix('v'),
                TextColumn::make('currentVersion.reviewed_by')->label('Review lawyer')
                    ->placeholder('Belum')
                    ->description(fn (Clause $record): ?string => $record->currentVersion?->reviewed_at?->translatedFormat('d M Y')),
            ])
            ->headerActions([
                Action::make('addClause')
                    ->label('Tambah pasal')
                    ->icon(Heroicon::OutlinedPlus)
                    ->schema($this->clauseSchema(withCode: true))
                    ->action(function (array $data): void {
                        DB::transaction(function () use ($data): void {
                            $clause = Clause::query()->create([
                                'code' => $data['code'],
                                'title' => $data['title'],
                                'is_required' => (bool) $data['is_required'],
                                'risk_level' => $data['risk_level'],
                            ]);
                            $clause->revise($data['body'], $data['reviewed_by'] ?: null);
                        });

                        Notification::make()->title('Pasal ditambahkan')->body('Kontrak yang sudah ada tidak berubah; pasal ini muncul di kontrak baru.')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('editClause')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->slideOver()
                    ->modalWidth('2xl')
                    ->fillForm(fn (Clause $record): array => [
                        'title' => $record->title,
                        'is_required' => $record->is_required,
                        'risk_level' => $record->risk_level,
                        'body' => $record->currentVersion?->body,
                        'reviewed_by' => $record->currentVersion?->reviewed_by,
                    ])
                    ->schema($this->clauseSchema(withCode: false))
                    ->action(function (Clause $record, array $data): void {
                        DB::transaction(function () use ($record, $data): void {
                            $record->update(['title' => $data['title'], 'is_required' => (bool) $data['is_required'], 'risk_level' => $data['risk_level']]);
                            $sameReviewer = ($data['reviewed_by'] ?: null) === $record->currentVersion?->reviewed_by;
                            $record->revise($data['body'], $sameReviewer ? null : ($data['reviewed_by'] ?: null));
                        });

                        Notification::make()->title('Pasal disimpan')->body('Teks baru dipakai saat kontrak berikutnya dikirim. Kontrak tersegel tetap memakai teks lamanya.')->success()->send();
                    }),
            ]);
    }

    /**
     * @return array<int, mixed>
     */
    protected function clauseSchema(bool $withCode): array
    {
        return array_values(array_filter([
            $withCode ? TextInput::make('code')->label('Kode')->placeholder('PSL-21')->required()->maxLength(32)->unique(Clause::class, 'code') : null,
            TextInput::make('title')->label('Judul pasal')->required()->maxLength(255),
            Toggle::make('is_required')->label('Wajib (hanya bisa dihapus dengan alasan)'),
            Select::make('risk_level')->label('Tingkat risiko')->options(ClauseRiskLevel::class)->default(ClauseRiskLevel::Rendah->value)->required(),
            Textarea::make('body')
                ->label('Teks pasal')
                ->rows(12)
                ->required()
                ->helperText('Isian otomatis: '.collect(DefaultClauses::Placeholders)->keys()->map(fn (string $key): string => '{{'.$key.'}}')->join(', ')),
            TextInput::make('reviewed_by')
                ->label('Direview oleh (lawyer)')
                ->helperText('Isi nama bila teks ini sudah direview. Pasal berisiko tinggi tanpa review diberi tanda di kontrak.')
                ->maxLength(255),
        ]));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }
}

<?php

namespace App\Filament\Admin\Resources\Projects\Schemas;

use App\Enums\DomainEnvironment;
use App\Enums\PaymentTermType;
use App\Enums\ProjectStatus;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Proyek')
                    ->columns(2)
                    ->schema([
                        Select::make('client_id')
                            ->label('Klien')
                            ->relationship(
                                'client',
                                'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query->where('is_active', true),
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('pics', [])),
                        TextInput::make('name')
                            ->label('Nama proyek')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label('Kode proyek')
                            ->helperText('Dipakai di nomor dokumen, mis. TSA-PORTAL.')
                            ->required()
                            ->maxLength(32)
                            ->alphaDash()
                            ->unique(ignoreRecord: true),
                        Select::make('status')
                            ->label('Status')
                            ->options(ProjectStatus::class)
                            ->default(ProjectStatus::Draft)
                            ->required(),
                        TextInput::make('contract_value')
                            ->label('Nilai kontrak')
                            ->prefix('Rp')
                            ->numeric()
                            ->minValue(0)
                            ->required()
                            ->default(0),
                        DatePicker::make('start_date')
                            ->label('Mulai kerja'),
                        DatePicker::make('end_date')
                            ->label('Selesai kerja')
                            ->afterOrEqual('start_date'),
                        Checkbox::make('skip_prd_gate')
                            ->label('PRD boleh difinalkan tanpa gerbang kelengkapan')
                            ->helperText('Bila dicentang, PRD bisa diusulkan final walau masih ada variabel/nilai yang kurang atau belum diputuskan.')
                            ->columnSpanFull(),
                    ]),
                Section::make('PIC proyek')
                    ->description('Hanya PIC yang dicentang yang bisa melihat proyek ini di portal klien.')
                    ->schema([
                        CheckboxList::make('pics')
                            ->hiddenLabel()
                            ->relationship(
                                'pics',
                                'name',
                                modifyQueryUsing: fn (Builder $query, Get $get): Builder => $query
                                    ->where('pics.client_id', $get('client_id'))
                                    ->where('pics.is_active', true),
                            )
                            ->columns(2)
                            ->noSearchResultsMessage('Belum ada PIC aktif untuk klien ini.'),
                    ]),
                Section::make('Termin pembayaran')
                    ->description('Total persen semua termin harus 100%.')
                    ->schema([
                        Repeater::make('paymentTerms')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('position')
                            ->columns(3)
                            ->defaultItems(0)
                            ->addActionLabel('Tambah termin')
                            ->schema([
                                TextInput::make('label')
                                    ->label('Label')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('percent')
                                    ->label('Persen')
                                    ->suffix('%')
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxValue(100)
                                    ->required(),
                                Select::make('type')
                                    ->label('Jenis')
                                    ->options(PaymentTermType::class)
                                    ->default(PaymentTermType::Milestone)
                                    ->required(),
                            ])
                            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                $items = collect($value ?? []);

                                if ($items->isEmpty()) {
                                    return;
                                }

                                $total = $items->sum(fn (array $item): int => (int) ($item['percent'] ?? 0));

                                if ($total !== 100) {
                                    $fail("Total termin {$total}%, harus 100%.");
                                }
                            }),
                    ]),
                Section::make('Domain proyek')
                    ->description('Dipakai ekstensi pelapor untuk mengenali proyek dari URL yang sedang dibuka.')
                    ->collapsible()
                    ->schema([
                        Repeater::make('projectDomains')
                            ->hiddenLabel()
                            ->relationship()
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel('Tambah domain')
                            ->schema([
                                TextInput::make('host')
                                    ->label('Host')
                                    ->placeholder('staging.tokosinar.id')
                                    ->required()
                                    ->maxLength(255)
                                    ->regex('/^[a-z0-9.-]+$/')
                                    ->distinct()
                                    ->unique(ignoreRecord: true),
                                Select::make('environment')
                                    ->label('Lingkungan')
                                    ->options(DomainEnvironment::class)
                                    ->default(DomainEnvironment::Staging)
                                    ->required(),
                            ]),
                    ]),
            ]);
    }
}

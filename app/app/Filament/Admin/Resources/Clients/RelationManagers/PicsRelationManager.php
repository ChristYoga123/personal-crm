<?php

namespace App\Filament\Admin\Resources\Clients\RelationManagers;

use App\Models\Pic;
use App\Support\PhoneNumber;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class PicsRelationManager extends RelationManager
{
    protected static string $relationship = 'pics';

    protected static ?string $title = 'PIC';

    protected static ?string $modelLabel = 'PIC';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule): Unique => $rule
                            ->where('client_id', $this->getOwnerRecord()->getKey())
                            ->whereNull('deleted_at'),
                    ),
                TextInput::make('whatsapp')
                    ->label('WhatsApp')
                    ->tel()
                    ->telRegex(PhoneNumber::Pattern)
                    ->placeholder('0812-3456-7890')
                    ->helperText('Boleh ditempel dari WhatsApp; disimpan sebagai +62….')
                    ->mutateStateForValidationUsing(fn (?string $state): ?string => PhoneNumber::normalize($state))
                    ->mutateDehydratedStateUsing(fn (?string $state): ?string => PhoneNumber::normalize($state))
                    ->validationMessages(['regex' => 'Nomor WhatsApp tidak valid. Contoh: 0812-3456-7890 atau +62 812-3456-7890.'])
                    ->maxLength(32),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->helperText('PIC nonaktif tidak bisa masuk portal klien.')
                    ->default(true),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                TextColumn::make('whatsapp')
                    ->label('WhatsApp'),
                ToggleColumn::make('is_active')
                    ->label('Aktif')
                    ->afterStateUpdated(fn (Pic $record, bool $state) => $record->update([
                        'deactivated_at' => $state ? null : now(),
                    ])),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah PIC')
                    ->after(function (Pic $record): void {
                        $record->sendInvitation();

                        Notification::make()
                            ->title('Undangan login dikirim ke '.$record->email)
                            ->success()
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('sendInvitation')
                    ->label('Kirim ulang undangan')
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->requiresConfirmation()
                    ->visible(fn (Pic $record): bool => $record->is_active)
                    ->action(function (Pic $record): void {
                        $record->sendInvitation();

                        Notification::make()
                            ->title('Undangan login dikirim ke '.$record->email)
                            ->success()
                            ->send();
                    }),
                EditAction::make()
                    ->mutateDataUsing(function (array $data, Pic $record): array {
                        $data['deactivated_at'] = $data['is_active'] ? null : ($record->deactivated_at ?? now());

                        return $data;
                    }),
            ]);
    }
}

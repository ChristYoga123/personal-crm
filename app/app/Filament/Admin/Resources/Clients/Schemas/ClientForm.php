<?php

namespace App\Filament\Admin\Resources\Clients\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ClientForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama legal')
                    ->required()
                    ->maxLength(255),
                TextInput::make('npwp')
                    ->label('NPWP')
                    ->maxLength(32),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->helperText('Klien nonaktif: semua PIC-nya tidak bisa masuk portal klien.')
                    ->default(true)
                    ->inline(false),
                Textarea::make('address')
                    ->label('Alamat')
                    ->columnSpanFull(),
                Textarea::make('notes')
                    ->label('Catatan internal')
                    ->columnSpanFull(),
            ]);
    }
}

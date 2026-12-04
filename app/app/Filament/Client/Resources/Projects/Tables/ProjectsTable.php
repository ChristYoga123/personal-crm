<?php

namespace App\Filament\Client\Resources\Projects\Tables;

use App\Filament\Client\Resources\Projects\ProjectResource;
use App\Models\Project;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Project $record): string => ProjectResource::getUrl('prd', ['record' => $record]))
            ->emptyStateHeading('Belum ada proyek')
            ->columns([
                TextColumn::make('name')->label('Proyek')->searchable()->weight('medium')
                    ->description(fn (Project $record): string => $record->code),
                TextColumn::make('client.name')->label('Klien'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('start_date')->label('Mulai')->date('d M Y'),
                TextColumn::make('end_date')->label('Selesai')->date('d M Y'),
            ]);
    }
}

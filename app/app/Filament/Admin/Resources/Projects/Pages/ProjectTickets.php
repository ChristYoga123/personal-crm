<?php

namespace App\Filament\Admin\Resources\Projects\Pages;

use App\Filament\Admin\Resources\Projects\ProjectResource;
use App\Filament\Concerns\ManagesProjectTickets;
use BackedEnum;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

class ProjectTickets extends Page implements HasTable
{
    use \App\Filament\Concerns\KeepsSubNavigationOrder;

    use InteractsWithRecord;
    use InteractsWithTable;
    use ManagesProjectTickets;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'Tiket';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::getResource()::canEdit($this->record), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Tiket · '.$this->record->name;
    }

    protected function isTeam(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $this->ticketsTable($table);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }
}

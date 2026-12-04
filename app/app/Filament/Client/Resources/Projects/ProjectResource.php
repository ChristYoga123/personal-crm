<?php

namespace App\Filament\Client\Resources\Projects;

use App\Filament\Client\Resources\Projects\Pages\ListProjects;
use App\Filament\Client\Resources\Projects\Pages\ProjectAcceptance;
use App\Filament\Client\Resources\Projects\Pages\ProjectInvoices;
use App\Filament\Client\Resources\Projects\Pages\ProjectRequests;
use App\Filament\Client\Resources\Projects\Pages\ProjectContract;
use App\Filament\Client\Resources\Projects\Pages\ProjectTickets;
use App\Filament\Client\Resources\Projects\Pages\ViewProjectPrd;
use App\Filament\Client\Resources\Projects\Tables\ProjectsTable;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?string $modelLabel = 'Proyek';

    protected static ?string $pluralModelLabel = 'Proyek saya';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /**
     * A PIC only ever sees projects it is assigned to; anything else is a 404.
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return parent::getEloquentQuery()->visibleToClientUser($user);
    }

    public static function table(Table $table): Table
    {
        return ProjectsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return Filament::auth()->user()?->isClient() ?? false;
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        $items = $page->generateNavigationItems([
            ViewProjectPrd::class,
            ProjectContract::class,
            ProjectRequests::class,
            ProjectTickets::class,
            ProjectAcceptance::class,
            ProjectInvoices::class,
        ]);

        $record = $page->getRecord();

        if (! $record instanceof Project) {
            return $items;
        }

        $counts = [
                ProjectAcceptance::getNavigationLabel() => $record->awaitingAcceptanceCount(),
                ProjectInvoices::getNavigationLabel() => $record->unpaidInvoiceCount(),
                ProjectTickets::getNavigationLabel() => $record->ticketsNeedingClientCount(),
                ProjectContract::getNavigationLabel() => $record->contractsNeedingClientCount(),
        ];

        $groups = [
            ProjectRequests::getNavigationLabel() => 'Masukan klien',
            ProjectTickets::getNavigationLabel() => 'Masukan klien',
            ProjectAcceptance::getNavigationLabel() => 'Serah terima',
            ProjectInvoices::getNavigationLabel() => 'Serah terima',
        ];

        foreach ($items as $item) {
            $item->group($groups[$item->getLabel()] ?? null);

            $count = $counts[$item->getLabel()] ?? 0;

            if ($count > 0) {
                $item->badge($count, 'warning');
            }
        }

        return $items;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'prd' => ViewProjectPrd::route('/{record}/prd'),
            'requests' => ProjectRequests::route('/{record}/requests'),
            'tickets' => ProjectTickets::route('/{record}/tickets'),
            'contract' => ProjectContract::route('/{record}/contract'),
            'acceptance' => ProjectAcceptance::route('/{record}/acceptance'),
            'invoices' => ProjectInvoices::route('/{record}/invoices'),
        ];
    }
}

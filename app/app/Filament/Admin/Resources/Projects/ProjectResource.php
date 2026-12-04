<?php

namespace App\Filament\Admin\Resources\Projects;

use App\Filament\Admin\Resources\Projects\Pages\CreateProject;
use App\Filament\Admin\Resources\Projects\Pages\EditProject;
use App\Filament\Admin\Resources\Projects\Pages\ListProjects;
use App\Filament\Admin\Resources\Projects\Pages\ManageProjectPrd;
use App\Filament\Admin\Resources\Projects\Pages\ProjectAcceptance;
use App\Filament\Admin\Resources\Projects\Pages\ProjectBoard;
use App\Filament\Admin\Resources\Projects\Pages\ProjectContract;
use App\Filament\Admin\Resources\Projects\Pages\ProjectDiscussion;
use App\Filament\Admin\Resources\Projects\Pages\ProjectInvoices;
use App\Filament\Admin\Resources\Projects\Pages\ProjectPrdAssistant;
use App\Filament\Admin\Resources\Projects\Pages\ProjectRequests;
use App\Filament\Admin\Resources\Projects\Pages\ProjectTickets;
use App\Filament\Admin\Resources\Projects\RelationManagers\BriefsRelationManager;
use App\Filament\Admin\Resources\Projects\Schemas\ProjectForm;
use App\Filament\Admin\Resources\Projects\Tables\ProjectsTable;
use App\Models\Project;
use BackedEnum;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static ?string $modelLabel = 'Proyek';

    protected static ?string $pluralModelLabel = 'Daftar proyek';

    public static function form(Schema $schema): Schema
    {
        return ProjectForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProjectsTable::configure($table);
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        $items = $page->generateNavigationItems([
            EditProject::class,
            ManageProjectPrd::class,
            ProjectDiscussion::class,
            ProjectPrdAssistant::class,
            ProjectContract::class,
            ProjectRequests::class,
            ProjectTickets::class,
            ProjectBoard::class,
            ProjectAcceptance::class,
            ProjectInvoices::class,
        ]);

        $record = $page->getRecord();

        if (! $record instanceof Project) {
            return $items;
        }

        $counts = [
            ProjectDiscussion::getNavigationLabel() => $record->openDiscussionCount(),
            ProjectRequests::getNavigationLabel() => $record->openRequestCount(),
            ProjectTickets::getNavigationLabel() => $record->ticketsNeedingTeamCount(),
        ];

        $groups = [
            ManageProjectPrd::getNavigationLabel() => 'PRD',
            ProjectDiscussion::getNavigationLabel() => 'PRD',
            ProjectPrdAssistant::getNavigationLabel() => 'PRD',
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

    public static function getRelations(): array
    {
        return [
            BriefsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'create' => CreateProject::route('/create'),
            'edit' => EditProject::route('/{record}/edit'),
            'prd-assistant' => ProjectPrdAssistant::route('/{record}/prd/assistant'),
            'prd' => ManageProjectPrd::route('/{record}/prd'),
            'discussion' => ProjectDiscussion::route('/{record}/discussion'),
            'requests' => ProjectRequests::route('/{record}/requests'),
            'tickets' => ProjectTickets::route('/{record}/tickets'),
            'contract' => ProjectContract::route('/{record}/contract'),
            'acceptance' => ProjectAcceptance::route('/{record}/acceptance'),
            'invoices' => ProjectInvoices::route('/{record}/invoices'),
            'board' => ProjectBoard::route('/{record}/board'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}

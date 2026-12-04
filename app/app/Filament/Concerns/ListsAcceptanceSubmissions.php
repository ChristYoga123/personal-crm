<?php

namespace App\Filament\Concerns;

use App\Enums\AcceptanceStatus;
use App\Models\AcceptanceSubmission;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Acceptance submissions of one project, shared by the admin and client panels (M15).
 *
 * @property Project $record
 */
trait ListsAcceptanceSubmissions
{
    /**
     * @param  array<int, Action>  $recordActions
     * @param  array<int, Action>  $headerActions
     */
    protected function acceptanceTable(Table $table, array $recordActions = [], array $headerActions = []): Table
    {
        return $table
            ->query(fn (): Builder => AcceptanceSubmission::query()
                ->whereRelation('milestone', 'project_id', $this->record->getKey())
                ->with(['milestone.paymentTerm', 'respondedByPic'])
                ->withCount('acceptanceRejections'))
            ->defaultSort('created_at', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentCheck)
            ->emptyStateHeading('Belum ada pengajuan penerimaan')
            ->columns([
                TextColumn::make('milestone.name')
                    ->label('Milestone')
                    ->weight('medium')
                    ->description(fn (AcceptanceSubmission $record): string => collect([
                        'Putaran '.$record->roundNumber(),
                        $record->milestone->paymentTerm?->label ? 'Termin: '.$record->milestone->paymentTerm->label : null,
                    ])->filter()->join(' · ')),
                TextColumn::make('features')
                    ->label('Fitur')
                    ->state(fn (AcceptanceSubmission $record): string => collect([
                        $record->acceptanceCriteria()->map(fn ($value) => $value->prdVariable->prdFeature->title)->unique()->join(', '),
                        ($cr = $record->acceptanceExtras()->where('kind', 'change_request')->with('forumThread')->get())->isNotEmpty() ? 'CR: '.$cr->map(fn ($extra) => $extra->forumThread->title)->join(', ') : null,
                        ($bonus = $record->acceptanceExtras()->where('kind', 'bonus')->with('forumThread')->get())->isNotEmpty() ? 'Bonus: '.$bonus->map(fn ($extra) => $extra->forumThread->title)->join(', ') : null,
                    ])->filter()->join(' · '))
                    ->wrap(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->description(fn (AcceptanceSubmission $record): ?string => $record->status === AcceptanceStatus::Ditolak ? "{$record->acceptance_rejections_count} AC tidak sesuai" : null),
                TextColumn::make('deadline_at')
                    ->label('Batas tanggapan')
                    ->dateTime('d M Y H:i')
                    ->description(fn (AcceptanceSubmission $record): ?string => $record->isAwaitingResponse() ? $record->deadline_at?->diffForHumans() : null),
                TextColumn::make('created_at')
                    ->label('Diajukan')
                    ->dateTime('d M Y'),
            ])
            ->headerActions($headerActions)
            ->recordActions([
                Action::make('viewSubmission')
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->slideOver()
                    ->modalWidth('2xl')
                    ->modalHeading(fn (AcceptanceSubmission $record): string => $record->milestone->name)
                    ->modalContent(fn (AcceptanceSubmission $record) => view('filament.partials.acceptance-submission', ['submission' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
                ...$recordActions,
            ]);
    }
}

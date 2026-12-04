<?php

namespace App\Filament\Concerns;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Invoices of one project, shared by the admin and client panels (M16).
 *
 * @property Project $record
 */
trait ListsInvoices
{
    /**
     * @param  array<int, Action>  $recordActions
     * @param  array<int, Action>  $headerActions
     */
    protected function invoiceTable(Table $table, bool $includeDrafts, array $recordActions = [], array $headerActions = []): Table
    {
        return $table
            ->query(fn (): Builder => Invoice::query()
                ->where('project_id', $this->record->getKey())
                ->when(! $includeDrafts, fn (Builder $query): Builder => $query->where('status', '!=', InvoiceStatus::Draf))
                ->with(['invoiceLines', 'payments']))
            ->defaultSort('created_at', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedBanknotes)
            ->emptyStateHeading('Belum ada invoice')
            ->columns([
                TextColumn::make('number')
                    ->label('Nomor')
                    ->placeholder('Draf')
                    ->weight('medium')
                    ->description(fn (Invoice $record): string => $record->invoiceLines->pluck('description')->join(', '))
                    ->wrap(),
                TextColumn::make('total')
                    ->label('Total')
                    ->formatStateUsing(fn (int $state): string => self::rupiah($state))
                    ->description(fn (Invoice $record): ?string => $record->paidAmount() > 0 && $record->status !== InvoiceStatus::Lunas
                        ? 'Sisa '.self::rupiah($record->outstandingAmount())
                        : null),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('due_at')
                    ->label('Jatuh tempo')
                    ->date('d M Y')
                    ->placeholder('—')
                    ->color(fn (Invoice $record): ?string => $record->status === InvoiceStatus::Terbit && $record->due_at?->isPast() ? 'danger' : null),
            ])
            ->headerActions($headerActions)
            ->recordActions([
                Action::make('openInvoice')
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('gray')
                    ->url(fn (Invoice $record): string => route('documents.invoice', $record), shouldOpenInNewTab: true),
                ...$recordActions,
            ]);
    }

    public static function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}

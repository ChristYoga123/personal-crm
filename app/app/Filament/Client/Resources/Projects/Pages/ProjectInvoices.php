<?php

namespace App\Filament\Client\Resources\Projects\Pages;

use App\Enums\InvoiceStatus;
use App\Filament\Client\Resources\Projects\ProjectResource;
use App\Filament\Concerns\ListsInvoices;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

/**
 * @property Project $record
 */
class ProjectInvoices extends Page implements HasTable
{
    use \App\Filament\Concerns\KeepsSubNavigationOrder;

    use InteractsWithRecord;
    use InteractsWithTable;
    use ListsInvoices;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'Tagihan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Tagihan · '.$this->record->name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $this->invoiceTable($table, includeDrafts: false, recordActions: [
            Action::make('uploadPayment')
                ->label('Unggah bukti bayar')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (Invoice $record): bool => $record->status === InvoiceStatus::Terbit)
                ->modalDescription('Tim akan mencocokkan dengan rekening lalu menandai invoice lunas.')
                ->fillForm(fn (Invoice $record): array => ['amount' => $record->outstandingAmount()])
                ->schema([
                    TextInput::make('amount')->label('Nominal yang ditransfer')->prefix('Rp')->integer()->minValue(1)->required(),
                    FileUpload::make('proof')
                        ->label('Bukti transfer')
                        ->disk('local')
                        ->directory('payment-proofs')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/*', 'application/pdf'])
                        ->maxSize(10240)
                        ->required(),
                ])
                ->action(function (Invoice $record, array $data): void {
                    /** @var User $user */
                    $user = Filament::auth()->user();
                    $pic = $this->record->picFor($user) ?? abort(403);

                    $record->submitPayment($pic, $data['proof'], (int) $data['amount']);

                    Notification::make()->title('Bukti bayar terkirim')->body('Kami akan memverifikasi secepatnya.')->success()->send();
                }),
        ]);
    }
}

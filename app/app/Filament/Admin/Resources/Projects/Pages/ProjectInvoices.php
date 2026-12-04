<?php

namespace App\Filament\Admin\Resources\Projects\Pages;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentTermType;
use App\Filament\Admin\Resources\Projects\ProjectResource;
use App\Filament\Concerns\ListsInvoices;
use App\Models\Bast;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentTerm;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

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

    protected static ?string $navigationLabel = 'Penagihan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::getResource()::canEdit($this->record), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Penagihan · '.$this->record->name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $this->invoiceTable($table, includeDrafts: true, headerActions: [
            Action::make('invoiceDownPayment')
                ->label('Invoice DP')
                ->icon(Heroicon::OutlinedPlus)
                ->color('gray')
                ->visible(fn (): bool => $this->openDownPaymentTerms() !== [])
                ->schema([
                    Select::make('payment_term_id')->label('Termin')->options(fn (): array => $this->openDownPaymentTerms())->required(),
                ])
                ->action(function (array $data): void {
                    Invoice::draftForDownPayment(PaymentTerm::query()->where('project_id', $this->record->getKey())->findOrFail($data['payment_term_id']));

                    Notification::make()->title('Draf invoice DP dibuat')->success()->send();
                }),
            Action::make('invoiceMilestone')
                ->label('Invoice dari BAST')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => $this->openBasts() !== [])
                ->modalDescription('Invoice termin milestone selalu merujuk BAST yang sudah terbit.')
                ->schema([
                    Select::make('bast_id')->label('BAST')->options(fn (): array => $this->openBasts())->required(),
                ])
                ->action(function (array $data): void {
                    Invoice::draftForBast($this->projectBasts()->findOrFail($data['bast_id']));

                    Notification::make()->title('Draf invoice dibuat')->success()->send();
                }),
            Action::make('invoiceChangeRequests')
                ->label('Invoice CR')
                ->icon(Heroicon::OutlinedPlus)
                ->color('warning')
                ->visible(fn (): bool => $this->bastsWithOpenChangeRequests() !== [])
                ->modalDescription('Satu baris per change request yang diserahkan di BAST ini dan belum ditagih.')
                ->schema([
                    Select::make('bast_id')->label('BAST')->options(fn (): array => $this->bastsWithOpenChangeRequests())->required(),
                ])
                ->action(function (array $data): void {
                    Invoice::draftForChangeRequests($this->projectBasts()->findOrFail($data['bast_id']));

                    Notification::make()->title('Draf invoice CR dibuat')->success()->send();
                }),
        ], recordActions: [
            Action::make('issueInvoice')
                ->label('Terbitkan')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (Invoice $record): bool => $record->status === InvoiceStatus::Draf)
                ->requiresConfirmation()
                ->modalDescription('Nomor invoice diberikan dan invoice tampil di portal klien.')
                ->action(function (Invoice $record): void {
                    $record->issue();

                    Notification::make()->title("Invoice {$record->number} terbit")->success()->send();
                }),
            Action::make('verifyPayment')
                ->label('Cek pembayaran')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('warning')
                ->visible(fn (Invoice $record): bool => $record->payments()->whereNull('verified_at')->exists())
                ->modalHeading('Cek bukti pembayaran')
                ->modalDescription('Cocokkan dengan mutasi rekening sebelum memverifikasi.')
                ->schema(fn (Invoice $record): array => [
                    Select::make('payment_id')
                        ->label('Bukti')
                        ->options($record->payments()->whereNull('verified_at')->with('uploadedByPic')->get()
                            ->mapWithKeys(fn (Payment $payment): array => [$payment->getKey() => self::rupiah((int) $payment->amount).' · '.$payment->uploadedByPic?->name.' · '.$payment->uploaded_at->translatedFormat('d M Y H:i')])
                            ->all())
                        ->helperText(fn ($get) => ($payment = Payment::query()->find($get('payment_id')))
                            ? new HtmlString('<a class="text-primary-600 underline" target="_blank" href="'.e($payment->proofFile->temporaryUrl()).'">Buka bukti transfer</a>')
                            : null)
                        ->live()
                        ->required(),
                    Radio::make('decision')
                        ->label('Hasil')
                        ->options(['verify' => 'Sesuai, uang sudah masuk', 'reject' => 'Tidak sesuai, minta unggah ulang'])
                        ->required(),
                ])
                ->action(function (Invoice $record, array $data): void {
                    $payment = $record->payments()->findOrFail($data['payment_id']);

                    if ($data['decision'] === 'verify') {
                        /** @var User $admin */
                        $admin = auth()->user();
                        $record->verifyPayment($payment, $admin);
                    } else {
                        $record->rejectPayment($payment);
                    }

                    Notification::make()->title('Status invoice: '.$record->fresh()->status->getLabel())->success()->send();
                }),
            Action::make('cancelInvoice')
                ->label('Batalkan')
                ->icon(Heroicon::OutlinedXMark)
                ->color('danger')
                ->visible(fn (Invoice $record): bool => ! in_array($record->status, [InvoiceStatus::Lunas, InvoiceStatus::Batal], true))
                ->schema([Textarea::make('reason')->label('Alasan')->required()])
                ->action(function (Invoice $record, array $data): void {
                    $record->cancel($data['reason']);

                    Notification::make()->title('Invoice dibatalkan')->success()->send();
                }),
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function openDownPaymentTerms(): array
    {
        return $this->record->paymentTerms()
            ->where('type', PaymentTermType::Dp)
            ->orderBy('position')
            ->get()
            ->reject(fn (PaymentTerm $term): bool => Invoice::termIsInvoiced($term))
            ->mapWithKeys(fn (PaymentTerm $term): array => [$term->getKey() => "{$term->label} · ".self::rupiah(Invoice::termAmount($term))])
            ->all();
    }

    /**
     * @return Builder<Bast>
     */
    protected function projectBasts(): Builder
    {
        return Bast::query()->whereRelation('acceptanceSubmission.milestone', 'project_id', $this->record->getKey());
    }

    /**
     * BASTs whose milestone term has no active invoice yet.
     *
     * @return array<string, string>
     */
    protected function openBasts(): array
    {
        return $this->projectBasts()
            ->with('acceptanceSubmission.milestone.paymentTerm')
            ->get()
            ->filter(fn (Bast $bast): bool => ($term = $bast->acceptanceSubmission->milestone->paymentTerm) !== null && ! Invoice::termIsInvoiced($term))
            ->mapWithKeys(fn (Bast $bast): array => [$bast->getKey() => "{$bast->number} · {$bast->acceptanceSubmission->milestone->name} · ".self::rupiah(Invoice::termAmount($bast->acceptanceSubmission->milestone->paymentTerm))])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected function bastsWithOpenChangeRequests(): array
    {
        return $this->projectBasts()
            ->with('acceptanceSubmission.milestone')
            ->get()
            ->mapWithKeys(function (Bast $bast): array {
                $requests = Invoice::uninvoicedChangeRequests($bast);

                return $requests->isEmpty() ? [] : [$bast->getKey() => "{$bast->number} · {$requests->count()} CR · ".self::rupiah((int) $requests->sum('cr_amount'))];
            })
            ->all();
    }
}

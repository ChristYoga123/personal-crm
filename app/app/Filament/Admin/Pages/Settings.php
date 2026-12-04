<?php

namespace App\Filament\Admin\Pages;

use App\Enums\DocumentType;
use App\Models\DocumentSequence;
use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * @property-read Schema $form
 */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $navigationLabel = 'Pengaturan';

    protected static ?string $title = 'Pengaturan';

    /**
     * @var list<string>
     */
    protected const Keys = [
        Setting::BusinessProfile,
        Setting::BankAccount,
        Setting::ContractDefaults,
        Setting::DocumentFormats,
        Setting::AcceptancePeriodDays,
        Setting::TicketAutoCloseDays,
        Setting::TicketReopenDays,
        Setting::WarrantyDays,
        Setting::InvoiceDueDays,
    ];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(collect(self::Keys)->mapWithKeys(fn (string $key): array => [$key => Setting::get($key)])->all());
    }

    public function form(Schema $schema): Schema
    {
        $days = fn (string $key, string $label, string $suffix, int $min, int $max, ?string $hint = null): TextInput => TextInput::make($key)
            ->label($label)
            ->suffix($suffix)
            ->integer()
            ->minValue($min)
            ->maxValue($max)
            ->required()
            ->hint($hint);

        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make('Usaha')
                            ->icon(Heroicon::OutlinedBuildingStorefront)
                            ->schema([
                                Fieldset::make('Identitas · tampil di PRD, kontrak, BAST, invoice')->columns(3)->schema([
                                    TextInput::make(Setting::BusinessProfile.'.name')->label('Nama usaha')->maxLength(255),
                                    TextInput::make(Setting::BusinessProfile.'.signer')->label('Penanda tangan')->maxLength(255),
                                    TextInput::make(Setting::BusinessProfile.'.signer_title')->label('Jabatan')->placeholder('Pemilik')->maxLength(255),
                                    TextInput::make(Setting::BusinessProfile.'.email')->label('Email')->email()->maxLength(255),
                                    TextInput::make(Setting::BusinessProfile.'.phone')->label('Telepon / WA')->tel()->maxLength(32),
                                    TextInput::make(Setting::BusinessProfile.'.npwp')->label('NPWP')->maxLength(32),
                                    Textarea::make(Setting::BusinessProfile.'.address')->label('Alamat')->rows(2)->columnSpanFull(),
                                ]),
                                Fieldset::make('Rekening · tujuan transfer di invoice')->columns(3)->schema([
                                    TextInput::make(Setting::BankAccount.'.bank')->label('Bank')->maxLength(64),
                                    TextInput::make(Setting::BankAccount.'.number')->label('Nomor rekening')->maxLength(64),
                                    TextInput::make(Setting::BankAccount.'.holder')->label('Atas nama')->maxLength(255),
                                ]),
                            ]),
                        Tab::make('Aturan')
                            ->icon(Heroicon::OutlinedClock)
                            ->schema([
                                Fieldset::make('Penerimaan & tagihan')->columns(3)->schema([
                                    $days(Setting::AcceptancePeriodDays, 'Masa uji penerimaan', 'hari kerja', 1, 60, 'lalu dianggap diterima'),
                                    $days(Setting::InvoiceDueDays, 'Jatuh tempo invoice', 'hari', 1, 90),
                                    $days(Setting::WarrantyDays, 'Masa garansi', 'hari', 0, 730, 'sejak BAST'),
                                ]),
                                Fieldset::make('Tiket')->columns(3)->schema([
                                    $days(Setting::TicketAutoCloseDays, 'Tutup otomatis', 'hari kerja', 1, 30, 'bila klien diam'),
                                    $days(Setting::TicketReopenDays, 'Bisa dibuka kembali', 'hari', 1, 90, 'setelah ditutup'),
                                ]),
                                Fieldset::make('Kontrak · default draf baru')->columns(3)->schema([
                                    TextInput::make(Setting::ContractDefaults.'.city')->label('Kota forum sengketa')->placeholder('Jember')->maxLength(255),
                                    TextInput::make(Setting::ContractDefaults.'.late_penalty_percent')->label('Denda telat bayar')->suffix('% / bulan')->numeric()->minValue(0)->maxValue(10),
                                ]),
                            ]),
                        Tab::make('Penomoran')
                            ->icon(Heroicon::OutlinedHashtag)
                            ->columns(2)
                            ->schema(collect(DocumentType::cases())
                                ->map(fn (DocumentType $type): TextInput => TextInput::make(Setting::DocumentFormats.'.'.$type->value)
                                    ->label($type->getLabel())
                                    ->required()
                                    ->maxLength(64)
                                    ->rule('regex:/\{SEQ\}/')
                                    ->validationMessages(['regex' => 'Format wajib memuat {SEQ}.'])
                                    ->live(onBlur: true)
                                    ->helperText(fn (Get $get): string => 'Contoh: '.DocumentSequence::render(
                                        (string) $get(Setting::DocumentFormats.'.'.$type->value),
                                        1,
                                        now(),
                                    ).' · Token {YYYY} {YY} {MM} {SEQ}'))
                                ->all()),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Simpan')
                                ->submit('save'),
                        ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        DB::transaction(function () use ($data): void {
            foreach ($data as $key => $value) {
                Setting::put($key, $value);
            }
        });

        Notification::make()
            ->title('Pengaturan disimpan')
            ->success()
            ->send();
    }
}

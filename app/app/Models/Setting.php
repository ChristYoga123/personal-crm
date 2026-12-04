<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
#[Table('settings', key: 'key', keyType: 'string', incrementing: false)]
class Setting extends Model
{
    public const BusinessProfile = 'business_profile';

    public const AcceptancePeriodDays = 'acceptance_period_days';

    public const TicketAutoCloseDays = 'ticket_auto_close_days';

    public const TicketReopenDays = 'ticket_reopen_days';

    public const DocumentFormats = 'document_formats';

    public const WarrantyDays = 'warranty_days';

    public const InvoiceDueDays = 'invoice_due_days';

    public const BankAccount = 'bank_account';

    public const ContractDefaults = 'contract_defaults';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }

    /**
     * Values used when a setting has never been saved.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            self::BusinessProfile => [
                'name' => '',
                'address' => '',
                'npwp' => '',
                'email' => '',
                'phone' => '',
                'signer' => '',
                'signer_title' => '',
            ],
            self::ContractDefaults => ['city' => '', 'late_penalty_percent' => 2],
            self::AcceptancePeriodDays => 5,
            self::TicketAutoCloseDays => 3,
            self::TicketReopenDays => 14,
            self::WarrantyDays => 30,
            self::InvoiceDueDays => 14,
            self::BankAccount => ['bank' => '', 'number' => '', 'holder' => ''],
            self::DocumentFormats => collect(DocumentType::cases())
                ->mapWithKeys(fn (DocumentType $type): array => [$type->value => $type->defaultFormat()])
                ->all(),
        ];
    }

    public static function get(string $key): mixed
    {
        return static::query()->find($key)?->value ?? static::defaults()[$key] ?? null;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}

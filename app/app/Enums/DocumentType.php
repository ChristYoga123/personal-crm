<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DocumentType: string implements HasLabel
{
    case Prd = 'prd';
    case Kontrak = 'kontrak';
    case Bast = 'bast';
    case Invoice = 'invoice';

    public function getLabel(): string
    {
        return match ($this) {
            self::Prd => 'PRD',
            self::Kontrak => 'Kontrak',
            self::Bast => 'BAST',
            self::Invoice => 'Invoice',
        };
    }

    /**
     * Format used until the admin changes it in Settings.
     */
    public function defaultFormat(): string
    {
        return match ($this) {
            self::Prd => 'PRD/{YYYY}/{SEQ}',
            self::Kontrak => 'KTR/{YYYY}/{SEQ}',
            self::Bast => 'BAST/{YYYY}/{SEQ}',
            self::Invoice => 'INV/{YYYY}/{SEQ}',
        };
    }
}

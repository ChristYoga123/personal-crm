<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InvoiceStatus: string implements HasColor, HasLabel
{
    case Draf = 'draf';
    case Terbit = 'terbit';
    case MenungguVerifikasi = 'menunggu_verifikasi';
    case Lunas = 'lunas';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Terbit => 'Menunggu pembayaran',
            self::MenungguVerifikasi => 'Menunggu verifikasi',
            self::Lunas => 'Lunas',
            self::Batal => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draf => 'gray',
            self::Terbit => 'info',
            self::MenungguVerifikasi => 'warning',
            self::Lunas => 'success',
            self::Batal => 'gray',
        };
    }
}

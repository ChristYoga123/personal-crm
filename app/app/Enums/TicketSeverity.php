<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TicketSeverity: string implements HasColor, HasLabel
{
    case Kritis = 'kritis';
    case Tinggi = 'tinggi';
    case Sedang = 'sedang';
    case Rendah = 'rendah';

    public function getLabel(): string
    {
        return match ($this) {
            self::Kritis => 'Kritis · sistem tidak bisa dipakai',
            self::Tinggi => 'Tinggi · fitur utama terganggu',
            self::Sedang => 'Sedang · ada jalan lain',
            self::Rendah => 'Rendah · tampilan / kecil',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Kritis => 'danger',
            self::Tinggi => 'warning',
            self::Sedang => 'info',
            self::Rendah => 'gray',
        };
    }
}

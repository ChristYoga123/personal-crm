<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TicketType: string implements HasColor, HasLabel
{
    case BelumTriase = 'belum_triase';
    case Bug = 'bug';
    case Cr = 'cr';
    case Duplikat = 'duplikat';
    case BukanMasalah = 'bukan_masalah';

    public function getLabel(): string
    {
        return match ($this) {
            self::BelumTriase => 'Belum ditinjau',
            self::Bug => 'Bug',
            self::Cr => 'Bukan bug · dialihkan ke Permintaan',
            self::Duplikat => 'Duplikat',
            self::BukanMasalah => 'Bantuan / pertanyaan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::BelumTriase => 'gray',
            self::Bug => 'danger',
            self::Cr => 'warning',
            self::Duplikat => 'gray',
            self::BukanMasalah => 'info',
        };
    }
}

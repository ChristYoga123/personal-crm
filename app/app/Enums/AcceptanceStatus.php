<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AcceptanceStatus: string implements HasColor, HasLabel
{
    case Menunggu = 'menunggu';
    case Diterima = 'diterima';
    case Ditolak = 'ditolak';
    case DeemedAccepted = 'deemed_accepted';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu tanggapan',
            self::Diterima => 'Diterima',
            self::Ditolak => 'Ditolak',
            self::DeemedAccepted => 'Dianggap diterima',
            self::Batal => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Menunggu => 'info',
            self::Diterima, self::DeemedAccepted => 'success',
            self::Ditolak => 'danger',
            self::Batal => 'gray',
        };
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ContractVersionStatus: string implements HasColor, HasLabel
{
    case Draf = 'draf';
    case Review = 'review';
    case Disetujui = 'disetujui';
    case Tersegel = 'tersegel';
    case Superseded = 'superseded';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Review => 'Menunggu persetujuan',
            self::Disetujui => 'Disetujui',
            self::Tersegel => 'Tersegel',
            self::Superseded => 'Digantikan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draf => 'gray',
            self::Review => 'warning',
            self::Disetujui => 'info',
            self::Tersegel => 'success',
            self::Superseded => 'gray',
        };
    }
}

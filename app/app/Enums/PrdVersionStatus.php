<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PrdVersionStatus: string implements HasLabel
{
    case Draf = 'draf';
    case Review = 'review';
    case KandidatFinal = 'kandidat_final';
    case Disetujui = 'disetujui';
    case Tersegel = 'tersegel';
    case Superseded = 'superseded';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Review => 'Review',
            self::KandidatFinal => 'Kandidat final',
            self::Disetujui => 'Disetujui',
            self::Tersegel => 'Tersegel',
            self::Superseded => 'Digantikan',
        };
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PrdFeatureStatus: string implements HasLabel
{
    case Incomplete = 'incomplete';
    case Lengkap = 'lengkap';

    public function getLabel(): string
    {
        return match ($this) {
            self::Incomplete => 'Belum lengkap',
            self::Lengkap => 'Lengkap',
        };
    }
}

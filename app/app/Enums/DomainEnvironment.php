<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DomainEnvironment: string implements HasLabel
{
    case Staging = 'staging';
    case Produksi = 'produksi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Staging => 'Staging',
            self::Produksi => 'Produksi',
        };
    }
}

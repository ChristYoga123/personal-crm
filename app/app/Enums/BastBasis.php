<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum BastBasis: string implements HasColor, HasLabel
{
    case Diterima = 'diterima';
    case Deemed = 'deemed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Diterima => 'Diterima klien',
            self::Deemed => 'Dianggap diterima',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Diterima => 'success',
            self::Deemed => 'warning',
        };
    }
}

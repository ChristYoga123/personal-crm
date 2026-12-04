<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PrdAiProposalStatus: string implements HasColor, HasLabel
{
    case Menunggu = 'menunggu';
    case Diterapkan = 'diterapkan';
    case Diabaikan = 'diabaikan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu',
            self::Diterapkan => 'Diterapkan',
            self::Diabaikan => 'Diabaikan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Menunggu => 'warning',
            self::Diterapkan => 'success',
            self::Diabaikan => 'gray',
        };
    }
}

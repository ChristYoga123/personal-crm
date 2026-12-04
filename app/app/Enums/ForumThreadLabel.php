<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ForumThreadLabel: string implements HasLabel
{
    case Umum = 'umum';
    case Kebutuhan = 'kebutuhan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Umum => 'Umum',
            self::Kebutuhan => 'Kebutuhan',
        };
    }
}

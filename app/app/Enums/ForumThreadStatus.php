<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ForumThreadStatus: string implements HasLabel
{
    case Terbuka = 'terbuka';
    case Diproses = 'diproses';

    public function getLabel(): string
    {
        return match ($this) {
            self::Terbuka => 'Terbuka',
            self::Diproses => 'Diproses',
        };
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TaskType: string implements HasColor, HasLabel
{
    case Fitur = 'fitur';
    case Bug = 'bug';
    case ChangeRequest = 'cr';
    case Lainnya = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Fitur => 'Fitur',
            self::Bug => 'Bug',
            self::ChangeRequest => 'CR',
            self::Lainnya => 'Lainnya',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Fitur => 'primary',
            self::Bug => 'danger',
            self::ChangeRequest => 'warning',
            self::Lainnya => 'gray',
        };
    }
}

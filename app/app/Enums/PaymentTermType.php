<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentTermType: string implements HasLabel
{
    case Dp = 'dp';
    case Milestone = 'milestone';

    public function getLabel(): string
    {
        return match ($this) {
            self::Dp => 'Uang muka',
            self::Milestone => 'Milestone',
        };
    }
}

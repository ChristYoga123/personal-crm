<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ClientQuestionStatus: string implements HasLabel
{
    case Terbuka = 'terbuka';
    case Dijawab = 'dijawab';
    case Dirumuskan = 'dirumuskan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Terbuka => 'Menunggu jawaban',
            self::Dijawab => 'Dijawab',
            self::Dirumuskan => 'Dirumuskan',
        };
    }
}

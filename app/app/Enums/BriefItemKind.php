<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum BriefItemKind: string implements HasLabel
{
    case Catatan = 'catatan';
    case KandidatFitur = 'kandidat_fitur';
    case IdeInternal = 'ide_internal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Catatan => 'Catatan',
            self::KandidatFitur => 'Kandidat fitur',
            self::IdeInternal => 'Ide internal',
        };
    }
}

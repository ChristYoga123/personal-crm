<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ScopeItemType: string implements HasLabel
{
    case TidakDikerjakan = 'tidak_dikerjakan';
    case FaseBerikutnya = 'fase_berikutnya';
    case TanggungJawabKlien = 'tanggung_jawab_klien';

    public function getLabel(): string
    {
        return match ($this) {
            self::TidakDikerjakan => 'Tidak dikerjakan',
            self::FaseBerikutnya => 'Fase berikutnya',
            self::TanggungJawabKlien => 'Tanggung jawab klien',
        };
    }
}

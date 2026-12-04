<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TicketStatus: string implements HasColor, HasLabel
{
    case Baru = 'baru';
    case Ditriase = 'ditriase';
    case Dikerjakan = 'dikerjakan';
    case MenungguKonfirmasi = 'menunggu_konfirmasi';
    case MenungguInfoKlien = 'menunggu_info_klien';
    case Ditutup = 'ditutup';

    public function getLabel(): string
    {
        return match ($this) {
            self::Baru => 'Baru',
            self::Ditriase => 'Ditinjau',
            self::Dikerjakan => 'Sedang diperbaiki',
            self::MenungguKonfirmasi => 'Menunggu konfirmasi klien',
            self::MenungguInfoKlien => 'Menunggu info klien',
            self::Ditutup => 'Ditutup',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Baru => 'info',
            self::Ditriase => 'info',
            self::Dikerjakan => 'warning',
            self::MenungguKonfirmasi => 'primary',
            self::MenungguInfoKlien => 'primary',
            self::Ditutup => 'gray',
        };
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProjectStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Berjalan = 'berjalan';
    case Selesai = 'selesai';
    case Arsip = 'arsip';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Berjalan => 'Berjalan',
            self::Selesai => 'Selesai',
            self::Arsip => 'Arsip',
        };
    }
}

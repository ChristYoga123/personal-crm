<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TicketCloseReason: string implements HasColor, HasLabel
{
    case Dikonfirmasi = 'dikonfirmasi';
    case TanpaKonfirmasi = 'tanpa_konfirmasi';
    case TidakDapatDiproses = 'tidak_dapat_diproses';
    case Duplikat = 'duplikat';
    case Ditolak = 'ditolak';
    case Dialihkan = 'dialihkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Dikonfirmasi => 'Selesai (dikonfirmasi klien)',
            self::TanpaKonfirmasi => 'Selesai (tanpa konfirmasi)',
            self::TidakDapatDiproses => 'Tidak dapat diproses',
            self::Duplikat => 'Duplikat',
            self::Ditolak => 'Ditolak',
            self::Dialihkan => 'Dialihkan ke Permintaan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Dikonfirmasi => 'success',
            self::TanpaKonfirmasi => 'success',
            self::TidakDapatDiproses => 'gray',
            self::Duplikat => 'gray',
            self::Ditolak => 'gray',
            self::Dialihkan => 'warning',
        };
    }
}

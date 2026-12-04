<?php

namespace App\Enums;

enum OutboxStatus: string
{
    case Antre = 'antre';
    case Terkirim = 'terkirim';
    case Gagal = 'gagal';
    case QueuedGagalKonfigurasi = 'queued_gagal_konfigurasi';
}
